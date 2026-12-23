const $ = (id) => document.getElementById(id);

async function loadConfig() {
  let defaults = {
    dokterv_url: "https://admin.dvlpid.my.id",
    kd_prov: "61",
    kd_kab: "04",
  };
  try {
    const resp = await fetch(chrome.runtime.getURL("defaults.json"));
    if (resp.ok) defaults = { ...defaults, ...(await resp.json()) };
  } catch {
    // Fallback to hardcoded defaults
  }

  const saved = await chrome.storage.local.get(["dokterv_url", "api_key", "kd_prov", "kd_kab"]);
  $("dokterv-url").value = saved.dokterv_url || defaults.dokterv_url || "";
  $("api-key").value = saved.api_key || "";
  $("kd-prov").value = saved.kd_prov || defaults.kd_prov || "61";
  $("kd-kab").value = saved.kd_kab || defaults.kd_kab || "04";

  if (!saved.api_key) {
    $("settings-box").open = true;
  }
}

function readConfig() {
  return {
    dokterv_url: $("dokterv-url").value.trim(),
    api_key: $("api-key").value.trim(),
    kd_prov: $("kd-prov").value.trim() || "61",
    kd_kab: $("kd-kab").value.trim() || "04",
  };
}

function readScope() {
  return {
    kegiatan_aktif: $("opt-aktif").checked,
    rangkaian: $("opt-rangkaian").checked,
    peserta: $("opt-peserta").checked,
    create_new_kegiatan_manmit: $("opt-create-new").checked,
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

async function refreshTokenStatus() {
  const res = await sendMsg({ type: "GET_TOKEN_STATUS" });
  if (res?.ok && res?.valid) {
    const user = res.meta?.user || "login";
    setBadge("badge-manmit", `Manmit: ${user}`, "badge-ok");
  } else {
    setBadge("badge-manmit", "Manmit: belum login", "badge-err");
  }
}

$("btn-save").addEventListener("click", async () => {
  await chrome.storage.local.set(readConfig());
  showResult("Pengaturan disimpan lokal.");
});

$("btn-test").addEventListener("click", async () => {
  const config = readConfig();
  await chrome.storage.local.set(config);
  setBadge("badge-dokterv", "Dokter-V: mengetes...", "badge-muted");
  const res = await sendMsg({ type: "TEST_DOKTERV", config });
  if (res?.ok) {
    setBadge("badge-dokterv", "Dokter-V: OK", "badge-ok");
    const c = res.data?.data?.counts || {};
    showResult(
      `Terhubung!\nMirror kegiatan: ${c.total_manmit_kegiatans ?? 0}\nLegacy terlindungi: ${c.legacy_protected ?? 0}\nPeserta diterima: ${c.pesertas_diterima ?? 0}\nBelum dialokasikan honor: ${c.pesertas_diterima_belum_dialokasikan ?? 0}`
    );
  } else {
    setBadge("badge-dokterv", "Dokter-V: gagal", "badge-err");
    showResult(res?.error || "Gagal terhubung ke Dokter-V.", true);
  }
});

async function executeSync(mode) {
  const config = readConfig();
  const scope = readScope();
  await chrome.storage.local.set(config);

  $("btn-preview").disabled = true;
  $("btn-sync").disabled = true;
  showResult(mode === "preview" ? "Mengambil data Manmit & menghitung diff..." : "Menyinkronkan ke Dokter-V...");

  try {
    const res = await sendMsg({ type: "RUN_SYNC", config, scope, mode });
    if (!res?.ok) {
      showResult(res?.error || "Sinkronisasi gagal.", true);
      return;
    }

    const s = res.data?.data?.stats || {};
    const title = mode === "preview" ? "PREVIEW DIFF (Dry-Run)" : "SYNC SELESAI";
    showResult(
      `${title}\n` +
      `Kegiatan diterima: ${s.kegiatan_total_received ?? 0}\n` +
      `- Baru: ${s.kegiatan_new ?? 0}\n` +
      `- Update mirror: ${s.kegiatan_updated ?? 0}\n` +
      `- Tidak berubah: ${s.kegiatan_unchanged ?? 0}\n` +
      `- Legacy dilindungi: ${s.kegiatan_legacy_protected ?? 0}\n` +
      `- Dibuat baru di Dokter-V: ${s.kegiatan_created_in_dokterv ?? 0}\n` +
      (scope.peserta
        ? `\nPeserta diterima: ${s.peserta_diterima ?? 0} / ${s.peserta_total_received ?? 0}\n` +
          `- Cocok ke mitras: ${s.peserta_matched_mitra ?? 0}\n` +
          `- Belum ada di mitras: ${s.peserta_unmatched_mitra ?? 0}\n` +
          `(Tidak ada alokasi honor otomatis)`
        : "")
    );
  } finally {
    $("btn-preview").disabled = false;
    $("btn-sync").disabled = false;
  }
}

$("btn-preview").addEventListener("click", () => executeSync("preview"));
$("btn-sync").addEventListener("click", () => executeSync("sync"));

loadConfig().then(refreshTokenStatus);
