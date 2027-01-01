const $ = (id) => document.getElementById(id);
const fmtRp = (n) => "Rp " + Math.round(Number(n || 0)).toLocaleString("id-ID");

function switchTab(name) {
  const isPok = name === "pok";
  $("tab-manmit").classList.toggle("active", !isPok);
  $("tab-pok").classList.toggle("active", isPok);
  $("panel-manmit").classList.toggle("hidden", isPok);
  $("panel-pok").classList.toggle("hidden", !isPok);
}

async function loadConfig() {
  let defaults = { dokterv_url: "https://admin.dvlpid.my.id", kd_prov: "61", kd_kab: "04" };
  try {
    const resp = await fetch(chrome.runtime.getURL("defaults.json"));
    if (resp.ok) defaults = { ...defaults, ...(await resp.json()) };
  } catch { /* ignore */ }

  const saved = await chrome.storage.local.get(["dokterv_url", "api_key", "kd_prov", "kd_kab"]);
  $("dokterv-url").value = saved.dokterv_url || defaults.dokterv_url || "";
  $("api-key").value = saved.api_key || "";
  $("kd-prov").value = saved.kd_prov || defaults.kd_prov || "61";
  $("kd-kab").value = saved.kd_kab || defaults.kd_kab || "04";

  if (!saved.api_key) $("settings-box").open = true;
}

function readConfig() {
  return {
    dokterv_url: $("dokterv-url").value.trim(),
    api_key: $("api-key").value.trim(),
    kd_prov: $("kd-prov").value.trim() || "61",
    kd_kab: $("kd-kab").value.trim() || "04",
  };
}

function setBadge(id, text, cls) {
  const el = $(id);
  el.textContent = text;
  el.className = `badge ${cls}`;
}

function showResult(text, isError = false) {
  const el = $("result");
  el.textContent = text;
  el.className = isError ? "result err" : "result";
}

function sendMsg(payload) {
  return new Promise((resolve) => chrome.runtime.sendMessage(payload, resolve));
}

async function refreshStatuses() {
  const res = await sendMsg({ type: "GET_TOKEN_STATUS" });
  if (!res?.ok) return;

  if (res.manmit?.valid) {
    setBadge("badge-manmit", `Manmit: ${res.manmit.meta?.user || "OK"}`, "badge-ok");
  } else {
    setBadge("badge-manmit", "Manmit: belum login", "badge-err");
  }

  if (res.backoffice?.valid && res.backoffice?.has_pok_request) {
    const pm = res.backoffice.pok_req_meta || {};
    const infoParts = [];
    if (pm.as_of_date) infoParts.push(`cut-off ${pm.as_of_date}`);
    if (pm.mode) infoParts.push(`mode ${pm.mode}`);
    const infoText = infoParts.length > 0 ? ` (${infoParts.join(" · ")})` : "";
    setBadge("badge-bo", pm.as_of_date ? `Backoffice: ${pm.as_of_date}` : "Backoffice: siap", "badge-ok");
    $("pok-hint").textContent = `Sesi & parameter Report POK siap${infoText}. Tahun anggaran mengikuti pilihan aktif di Backoffice (tampil di hasil Preview/Sync).`;
  } else if (res.backoffice?.valid) {
    setBadge("badge-bo", "Backoffice: buka POK", "badge-muted");
    $("pok-hint").textContent = "Sesi aktif. Buka / refresh halaman Report POK di Backoffice agar parameter satker & tahun tertangkap.";
  } else {
    setBadge("badge-bo", "Backoffice: belum", "badge-err");
  }

  // Auto-pilih tab sesuai tab browser yang sedang aktif
  if (!res.manmit?.valid && res.backoffice?.valid) switchTab("pok");
}

$("tab-manmit").addEventListener("click", () => switchTab("manmit"));
$("tab-pok").addEventListener("click", () => switchTab("pok"));

function syncSplitToggleState() {
  const enabled = $("opt-create-new").checked;
  $("opt-split-stage").disabled = !enabled;
  if (!enabled) $("opt-split-stage").checked = false;
}
$("opt-create-new").addEventListener("change", syncSplitToggleState);
syncSplitToggleState();

$("btn-save").addEventListener("click", async () => {
  await chrome.storage.local.set(readConfig());
  showResult("Pengaturan disimpan lokal.");
});

$("btn-test").addEventListener("click", async () => {
  const config = readConfig();
  await chrome.storage.local.set(config);
  showResult("Mengetes koneksi ke Dokter-V...");
  const res = await sendMsg({ type: "TEST_DOKTERV", config });
  if (!res?.ok) {
    showResult(res?.error || "Gagal terhubung ke Dokter-V.", true);
    return;
  }
  const m = res.data?.manmit?.counts || {};
  const p = res.data?.pok?.latest_snapshot || null;
  showResult(
    `Terhubung ke Dokter-V!\n` +
    `Manmit mirror: ${m.total_manmit_kegiatans ?? 0} kegiatan\n` +
    `POK terakhir: ${p ? `TA ${p.tahun} (${p.items_count} item, ${p.as_of_date})` : "belum ada snapshot"}`
  );
});

async function runManmit(mode) {
  const config = readConfig();
  await chrome.storage.local.set(config);
  const scope = {
    kegiatan_aktif: true,
    rangkaian: true,
    all_statuses: true,
    include_inactive_surveys: $("opt-inactive").checked,
    survey_filter: $("opt-filter").value.trim(),
    peserta: $("opt-peserta").checked,
    create_new_kegiatan_manmit: $("opt-create-new").checked,
    split_by_stage: $("opt-split-stage").checked,
  };
  $("btn-preview").disabled = true;
  $("btn-sync").disabled = true;
  showResult(mode === "preview" ? "Menghitung diff Manmit..." : "Menyinkronkan Manmit...");
  try {
    const res = await sendMsg({ type: "RUN_SYNC", config, scope, mode });
    if (!res?.ok) { showResult(res?.error || "Gagal.", true); return; }
    const s = res.data?.data?.stats || {};
    const dbg = res.debug || {};
    const srcInfo = scope.rangkaian
      ? `\nSumber: list/0=${dbg.survei_list_0 ?? 0}, list/1=${dbg.survei_list_1 ?? 0}, list/2=${dbg.survei_list_2 ?? 0}, discan=${dbg.survei_scanned ?? 0} survei, keg_rows=${dbg.keg_rows_found ?? 0}` +
        ((dbg.keg_errors ?? 0) > 0 ? `, err=${dbg.keg_errors}` : "") +
        ((dbg.survei_list_1 ?? 0) === 0 && dbg.survei_list_1_keys ? `\n[debug list/1 keys: ${dbg.survei_list_1_keys}]` : "") +
        (scope.include_inactive_surveys && (dbg.survei_list_2 ?? 0) === 0 && dbg.survei_list_2_keys ? `\n[debug list/2 keys: ${dbg.survei_list_2_keys}]` : "") +
        (dbg.survei_list_1 > 0 && dbg.survei_scanned === 0 && dbg.survei_sample_keys ? `\n[debug survei item keys: ${dbg.survei_sample_keys}]` : "")
      : "";
    showResult(
      `${mode === "preview" ? "PREVIEW MANMIT" : "SYNC MANMIT SELESAI"}\n` +
      `Diterima: ${s.kegiatan_total_received ?? 0}${srcInfo}\n` +
      `- Baru: ${s.kegiatan_new ?? 0}\n- Update: ${s.kegiatan_updated ?? 0}\n` +
      `- Legacy dilindungi: ${s.kegiatan_legacy_protected ?? 0}\n- Dibuat baru: ${s.kegiatan_created_in_dokterv ?? 0}` +
      ((s.kegiatan_grouped_in_dokterv ?? 0) > 0 ? `\n- Digabung ke induk: ${s.kegiatan_grouped_in_dokterv}` : "") +
      (scope.peserta ? `\nPeserta diterima: ${s.peserta_diterima ?? 0} / ${s.peserta_total_received ?? 0}` : "")
    );
  } finally {
    $("btn-preview").disabled = false;
    $("btn-sync").disabled = false;
  }
}

async function runPok(mode) {
  const config = readConfig();
  await chrome.storage.local.set(config);
  $("btn-pok-preview").disabled = true;
  $("btn-pok-sync").disabled = true;
  showResult(mode === "preview" ? "Mengambil Report POK & menghitung diff..." : "Menyinkronkan snapshot POK...");
  try {
    const res = await sendMsg({ type: "RUN_POK_SYNC", config, mode });
    if (!res?.ok) { showResult(res?.error || "Gagal sync POK.", true); return; }
    const s = res.data?.data?.stats || {};
    const d = s.diff || {};
    const cutOff = res.meta?.as_of_date ? ` · Cut-off ${res.meta.as_of_date}` : "";
    showResult(
      `${mode === "preview" ? "PREVIEW POK" : "SYNC POK SELESAI"} (TA ${s.tahun}${cutOff})\n` +
      `Item: ${s.items_valid ?? 0} (baru: ${d.new ?? 0}, ubah: ${d.changed ?? 0}, hapus: ${d.removed ?? 0})\n` +
      `Pagu: ${fmtRp(s.total_pagu)}\n` +
      `Self Blocking: ${fmtRp(s.total_self_blocking)}\n` +
      `Booked: ${fmtRp(s.total_booked)}\n` +
      `Realisasi: ${fmtRp(s.total_realisasi)}\n` +
      `Sisa: ${fmtRp(s.total_sisa)}` +
      (s.unchanged ? "\n(Identik dengan snapshot terakhir — tidak duplikat)" : "")
    );
  } finally {
    $("btn-pok-preview").disabled = false;
    $("btn-pok-sync").disabled = false;
  }
}

$("btn-preview").addEventListener("click", () => runManmit("preview"));
$("btn-sync").addEventListener("click", () => runManmit("sync"));
$("btn-pok-preview").addEventListener("click", () => runPok("preview"));
$("btn-pok-sync").addEventListener("click", () => runPok("sync"));

loadConfig().then(refreshStatuses);
