// Dokter-V BPS Sync v2.0.0 — MV3 Service Worker
// PENTING:
// 1. Token JWT Manmit & Backoffice HANYA disimpan di chrome.storage.session (memori browser).
// 2. Token JWT BPS TIDAK PERNAH dikirim ke server Dokter-V.
// 3. Komunikasi ke Dokter-V memakai API Key (spk_...) milik operator.

importScripts("pok-proto.js");

const MANMIT_API_BASE = "https://mitra-api.bps.go.id";
const BACKOFFICE_POK_URL = "https://backoffice.bps.go.id/v2020/api/bps.backoffice.anggaran.reportpok.ReportpokService/GetReportPOK";
const EXT_VERSION = "2.3.0";

function bytesToBase64(bytes) {
  let binary = "";
  for (let i = 0; i < bytes.length; i++) binary += String.fromCharCode(bytes[i]);
  return btoa(binary);
}

function base64ToBytes(b64) {
  const binary = atob(b64);
  const out = new Uint8Array(binary.length);
  for (let i = 0; i < binary.length; i++) out[i] = binary.charCodeAt(i);
  return out;
}

// 1. Tangkap JWT Manmit dari traffic normal ke mitra-api.bps.go.id
chrome.webRequest.onBeforeSendHeaders.addListener(
  (details) => {
    for (const h of details.requestHeaders || []) {
      if (h.name.toLowerCase() === "authorization" && /^Bearer\s+/i.test(h.value || "")) {
        const claims = PokProto.decodeJwtPayload(h.value);
        chrome.storage.session.set({
          manmit_jwt: h.value.trim(),
          manmit_jwt_meta: {
            captured_at: Date.now(),
            exp: claims?.exp || null,
            user: claims?.un || null,
          },
        });
        break;
      }
    }
  },
  { urls: ["https://mitra-api.bps.go.id/*"] },
  ["requestHeaders"]
);

// 2. Tangkap JWT Backoffice dari traffic normal ke backoffice.bps.go.id/v2020/api/*
chrome.webRequest.onBeforeSendHeaders.addListener(
  (details) => {
    for (const h of details.requestHeaders || []) {
      if (h.name.toLowerCase() === "authorization" && /^Bearer\s+/i.test(h.value || "")) {
        const claims = PokProto.decodeJwtPayload(h.value);
        chrome.storage.session.set({
          bo_jwt: h.value.trim(),
          bo_jwt_meta: {
            captured_at: Date.now(),
            exp: claims?.exp || null,
            user: claims?.nama || claims?.name || claims?.sub || null,
            satker_kode: (claims?.["kode-provinsi"] || "") + (claims?.["kode-kabupaten"] || ""),
          },
        });
        break;
      }
    }
  },
  { urls: ["https://backoffice.bps.go.id/v2020/api/*"] },
  ["requestHeaders"]
);

// 3. Tangkap raw requestBody GetReportPOK terakhir agar id_satker/id_tahun/nip_lama tidak di-hardcode
chrome.webRequest.onBeforeRequest.addListener(
  (details) => {
    const raw = details?.requestBody?.raw?.[0]?.bytes;
    if (raw && raw.byteLength > 0) {
      const bytes = new Uint8Array(raw);
      const reqMeta = PokProto.extractPokRequestMeta(bytes);
      chrome.storage.session.set({
        bo_pok_req_b64: bytesToBase64(bytes),
        bo_pok_req_meta: reqMeta,
        bo_pok_req_at: Date.now(),
      });
    }
  },
  { urls: [BACKOFFICE_POK_URL] },
  ["requestBody"]
);

function checkJwt(token, meta, label, hintUrl) {
  if (!token) return { valid: false, reason: `Belum terdeteksi token ${label}. Buka & refresh ${hintUrl}.` };
  const nowSec = Math.floor(Date.now() / 1000);
  if (meta?.exp && nowSec >= meta.exp) {
    return { valid: false, reason: `Token ${label} kedaluwarsa. Refresh tab ${hintUrl}.`, meta };
  }
  return { valid: true, token, meta };
}

async function getAllSessionStatuses() {
  const res = await chrome.storage.session.get([
    "manmit_jwt", "manmit_jwt_meta",
    "bo_jwt", "bo_jwt_meta", "bo_pok_req_b64", "bo_pok_req_meta", "bo_pok_req_at",
  ]);
  const manmit = checkJwt(res.manmit_jwt, res.manmit_jwt_meta, "Manmit", "manajemen-mitra.bps.go.id");
  const backoffice = checkJwt(res.bo_jwt, res.bo_jwt_meta, "Backoffice", "backoffice.bps.go.id/#/anggaran/report-pok");
  return {
    manmit: { valid: manmit.valid, meta: manmit.meta || null, reason: manmit.reason || null },
    backoffice: {
      valid: backoffice.valid,
      meta: backoffice.meta || null,
      reason: backoffice.reason || null,
      has_pok_request: Boolean(res.bo_pok_req_b64),
      pok_req_meta: res.bo_pok_req_meta || null,
      pok_req_at: res.bo_pok_req_at || null,
    },
  };
}

async function fetchManmit(path, token) {
  const resp = await fetch(`${MANMIT_API_BASE}${path}`, {
    method: "GET",
    headers: { accept: "*/*", authorization: token, "x-app-name": "manajemen-mitra" },
    credentials: "include",
  });
  if (!resp.ok) throw new Error(`Manmit API ${resp.status} pada ${path}`);
  return resp.json();
}

function stripSensitiveMitraFields(row) {
  const detail = row?.mitra_detail || {};
  return {
    id_mitra: String(row?.id_mitra ?? detail?.id_mitra ?? "").trim(),
    sobat_id: String(row?.sobat_id ?? detail?.sobat_id ?? "").trim(),
    nama_lengkap: String(row?.nama_lengkap ?? detail?.nama_lengkap ?? "").trim(),
    id_posisi: String(row?.id_posisi ?? "").trim(),
    nama_pos: String(row?.nama_pos ?? "").trim(),
    status: String(row?.status ?? "").trim(),
    ket_status: String(row?.ket_status ?? "").trim(),
    is_nik_verified: Boolean(row?.is_nik_verified || detail?.is_nik_verified),
    kd_prov: String(row?.kd_prov ?? "").trim(),
    kd_kab: String(row?.kd_kab ?? "").trim(),
    CreatedAt: row?.CreatedAt || null,
    UpdatedAt: row?.UpdatedAt || null,
  };
}

function extractArray(res, preferredKeys = []) {
  if (Array.isArray(res)) return res;
  if (!res || typeof res !== "object") return [];
  for (const key of preferredKeys) {
    if (Array.isArray(res[key])) return res[key];
  }
  if (Array.isArray(res.data)) return res.data;
  if (res.data && typeof res.data === "object") {
    for (const key of preferredKeys) {
      if (Array.isArray(res.data[key])) return res.data[key];
    }
    for (const val of Object.values(res.data)) {
      if (Array.isArray(val)) return val;
    }
  }
  for (const val of Object.values(res)) {
    if (Array.isArray(val)) return val;
  }
  return [];
}

function summarizeKeys(res) {
  if (Array.isArray(res)) return `array(${res.length})`;
  if (!res || typeof res !== "object") return typeof res;
  return Object.keys(res).slice(0, 6).join(",");
}

function normalizeKegiatanItem(item, sourceEndpoint) {
  return {
    kd_survei: String(item?.kd_survei ?? "").trim(),
    id_kegiatan: String(item?.id_kegiatan ?? "").trim(),
    nama_kegiatan: String(item?.nama_kegiatan ?? "").trim(),
    nama_survei: String(item?.nama_survei ?? item?.kd_survei ?? "").trim(),
    tgl_mulai: item?.tgl_mulai || null,
    tgl_selesai: item?.tgl_selesai || null,
    tgl_rek_mulai: item?.tgl_rek_mulai || item?.tgl_rekrutmen_mulai || null,
    tgl_rek_selesai:
      item?.tgl_rek_selesai ||
      item?.tgl_rekrutmen_selesai ||
      item?.tgl_rektrutmen_selesai || // typo asli pada API BPS
      null,
    status_keg: item?.status_keg ?? null,
    tahun: item?.tahun ?? null,
    is_cocard_published: item?.is_cocard_published ?? "0",
    view_mitra: item?.view_mitra ?? "0",
    source_endpoint: sourceEndpoint,
  };
}

async function runWithConcurrency(items, limit, worker) {
  const results = [];
  let idx = 0;
  const runners = Array.from({ length: Math.min(limit, items.length) }, async () => {
    while (idx < items.length) {
      const current = items[idx++];
      results.push(await worker(current));
    }
  });
  await Promise.all(runners);
  return results;
}

function parseSurveyFilter(raw) {
  return String(raw || "")
    .split(",")
    .map((s) => s.trim().toUpperCase())
    .filter(Boolean);
}

function matchesSurveyFilter(kdSurvei, namaSurvei, tokens) {
  if (!tokens.length) return true;
  const hay = `${kdSurvei} ${namaSurvei}`.toUpperCase();
  return tokens.some((t) => hay.includes(t));
}

async function collectManmitPayload(config, scope) {
  const res = await chrome.storage.session.get(["manmit_jwt", "manmit_jwt_meta"]);
  const session = checkJwt(res.manmit_jwt, res.manmit_jwt_meta, "Manmit", "manajemen-mitra.bps.go.id");
  if (!session.valid) throw new Error(session.reason);
  const token = session.token;

  const kdProv = String(config.kd_prov || "61").trim();
  const kdKab = String(config.kd_kab || "04").trim();
  const satkerKode = `${kdProv}${kdKab}`;
  const filterTokens = parseSurveyFilter(scope.survey_filter);

  const kegMap = new Map();
  const surveyMeta = new Map(); // kd_survei -> { nama_survei, status_survei }
  const debugStats = {
    survei_list_0: 0,
    survei_list_1: 0,
    survei_list_2: 0,
    survei_list_0_keys: "",
    survei_list_1_keys: "",
    survei_list_2_keys: "",
    survei_sample_keys: "",
    survei_scanned: 0,
    keg_requests: 0,
    keg_rows_found: 0,
    keg_errors: 0,
    keg_error_sample: "",
  };

  const addKeg = (item, source) => {
    const kd = String(item?.kd_survei ?? item?.kode_survei ?? "").trim();
    const idKeg = String(item?.id_kegiatan ?? item?.id_keg ?? "").trim();
    const namaKeg = String(item?.nama_kegiatan ?? item?.nama_keg ?? item?.nama ?? "").trim();
    if (!kd || !idKeg || !namaKeg) return;
    const namaSurvei = String(
      item?.nama_survei ?? surveyMeta.get(kd)?.nama_survei ?? kd
    ).trim();
    if (!matchesSurveyFilter(kd, namaSurvei, filterTokens)) return;

    const key = `${kd.toUpperCase()}|${idKeg}|${namaKeg.toLowerCase()}`;
    if (!kegMap.has(key)) {
      kegMap.set(key, normalizeKegiatanItem({
        ...item,
        kd_survei: kd,
        id_kegiatan: idKeg,
        nama_kegiatan: namaKeg,
        nama_survei: namaSurvei,
      }, source));
    }
  };

  if (scope.kegiatan_aktif) {
    const data = await fetchManmit("/api/dashboard/kegiatan-aktif", token);
    for (const item of data?.data || []) {
      if (item?.kd_survei && item?.nama_survei) {
        surveyMeta.set(String(item.kd_survei).trim(), {
          nama_survei: String(item.nama_survei).trim(),
          status_survei: "aktif",
        });
      }
      addKeg(item, "kegiatan-aktif");
    }
  }

  if (scope.rangkaian) {
    // 1. Ambil daftar survei belum berjalan (/list/0), berjalan (/list/1), dan opsional selesai (/list/2)
    const listTypes = scope.include_inactive_surveys ? [0, 1, 2] : [0, 1];
    for (const listType of listTypes) {
      try {
        const sRes = await fetchManmit(`/api/survei/list/${listType}`, token);
        const list = extractArray(sRes, ["surveis", "list_survei", "survei", "list", "data"]);
        debugStats[`survei_list_${listType}`] = list.length;
        debugStats[`survei_list_${listType}_keys`] = summarizeKeys(sRes);
        if (!debugStats.survei_sample_keys && list.length > 0 && list[0] && typeof list[0] === "object") {
          debugStats.survei_sample_keys = Object.keys(list[0]).slice(0, 8).join(",");
        }
        for (const s of list) {
          const kd = String(s?.kd_survei ?? s?.kode_survei ?? s?.kode ?? s?.kd ?? "").trim();
          if (!kd) continue;
          const nama = String(s?.nama_survei ?? s?.nama ?? kd).trim();
          if (!surveyMeta.has(kd)) {
            surveyMeta.set(kd, {
              nama_survei: nama,
              status_survei: s?.status || (listType === 0 ? "Belum Berjalan" : listType === 1 ? "Berjalan" : "Selesai"),
              tipe_survei: s?.tipe || null,
            });
          }
        }
      } catch (err) {
        debugStats[`survei_list_${listType}_keys`] = `ERR:${err?.message || err}`;
      }
    }

    // 2. Scan SELURUH survei (tanpa hardcap 40!) dengan filter opsional kode/tahun
    const targetSurveys = Array.from(surveyMeta.entries())
      .filter(([kd, info]) => matchesSurveyFilter(kd, info.nama_survei, filterTokens))
      .map(([kd]) => kd);

    debugStats.survei_scanned = targetSurveys.length;

    // 3. Tarik SEMUA status kegiatan (0 = belum mulai / lain, 1 = aktif, 2 = selesai)
    const kegStatuses = scope.all_statuses !== false ? [0, 1, 2] : [1];
    const tasks = [];
    for (const kd of targetSurveys) {
      for (const st of kegStatuses) {
        tasks.push({ kd, st });
      }
    }
    debugStats.keg_requests = tasks.length;

    await runWithConcurrency(tasks, 6, async ({ kd, st }) => {
      try {
        const listRes = await fetchManmit(
          `/api/keg/list/ks/${encodeURIComponent(kd)}/2/0/${st}?p=${encodeURIComponent(kdProv)}&k=${encodeURIComponent(kdKab)}`,
          token
        );
        const list = extractArray(listRes, ["keg_surveis", "kegiatans", "keg_list", "list", "data"]);
        debugStats.keg_rows_found += list.length;
        for (const row of list) {
          addKeg({
            ...row,
            kd_survei: row?.kd_survei || kd,
            nama_survei: row?.nama_survei || surveyMeta.get(kd)?.nama_survei || kd,
            tgl_mulai: row?.tgl_mulai ?? row?.tgl_keg_mulai ?? row?.mulai ?? null,
            tgl_selesai: row?.tgl_selesai ?? row?.tgl_keg_selesai ?? row?.selesai ?? null,
            tgl_rek_mulai: row?.tgl_rek_mulai ?? row?.tgl_rekrutmen_mulai ?? null,
            tgl_rek_selesai: row?.tgl_rek_selesai ?? row?.tgl_rekrutmen_selesai ?? row?.tgl_rektrutmen_selesai ?? null,
          }, `keg/list/ks:${st}`);
        }
      } catch (err) {
        debugStats.keg_errors++;
        if (!debugStats.keg_error_sample) debugStats.keg_error_sample = String(err?.message || err);
      }
    });
  }

  const kegiatans = Array.from(kegMap.values());
  const pesertas = [];

  if (scope.peserta && kegiatans.length > 0) {
    await runWithConcurrency(kegiatans, 4, async (keg) => {
      try {
        const list = await fetchManmit(
          `/api/mitra/listv3/${encodeURIComponent(keg.kd_survei)}/${encodeURIComponent(keg.id_kegiatan)}/${encodeURIComponent(kdProv)}/${encodeURIComponent(kdKab)}`,
          token
        );
        const rows = extractArray(list, ["mitras", "mitra", "list_mitra", "list", "data"]);
        const cleaned = rows.map(stripSensitiveMitraFields).filter((r) => r.id_mitra !== "");
        if (cleaned.length > 0) {
          pesertas.push({
            kd_survei: keg.kd_survei,
            id_kegiatan: keg.id_kegiatan,
            nama_kegiatan: keg.nama_kegiatan,
            items: cleaned,
          });
        }
      } catch { /* skip kegiatan tanpa listv3 */ }
    });
  }

  return {
    satker_kode: satkerKode,
    extension_version: EXT_VERSION,
    options: {
      create_new_kegiatan_manmit: Boolean(scope.create_new_kegiatan_manmit),
      split_by_stage: Boolean(scope.split_by_stage),
    },
    kegiatans,
    pesertas,
    _debug: debugStats,
  };
}

async function collectPokPayload(config) {
  const res = await chrome.storage.session.get(["bo_jwt", "bo_jwt_meta", "bo_pok_req_b64"]);
  const session = checkJwt(res.bo_jwt, res.bo_jwt_meta, "Backoffice", "backoffice.bps.go.id/#/anggaran/report-pok");
  if (!session.valid) throw new Error(session.reason);
  if (!res.bo_pok_req_b64) {
    throw new Error("Parameter POK belum tertangkap. Buka/refresh halaman Report POK di Backoffice lalu coba lagi.");
  }

  const reqBytes = base64ToBytes(res.bo_pok_req_b64);
  const resp = await fetch(BACKOFFICE_POK_URL, {
    method: "POST",
    headers: {
      accept: "application/grpc-web+proto",
      "content-type": "application/grpc-web+proto",
      authorization: session.token,
    },
    body: reqBytes,
    credentials: "include",
  });
  if (!resp.ok) throw new Error(`Backoffice POK HTTP ${resp.status}`);

  const buffer = await resp.arrayBuffer();
  const decoded = PokProto.decodePokResponse(buffer);
  const kdProv = String(config.kd_prov || "61").trim();
  const kdKab = String(config.kd_kab || "04").trim();

  decoded.meta.satker_kode = session.meta?.satker_kode || `${kdProv}${kdKab}`;
  return {
    extension_version: EXT_VERSION,
    meta: decoded.meta,
    items: decoded.items,
  };
}

async function postToDokterV(config, path, payload) {
  const baseUrl = String(config.dokterv_url || "").replace(/\/+$/, "");
  const apiKey = String(config.api_key || "").trim();
  if (!baseUrl) throw new Error("URL Dokter-V belum diisi.");
  if (!apiKey) throw new Error("API Key Dokter-V (spk_...) belum diisi.");

  const resp = await fetch(`${baseUrl}${path}`, {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
      Accept: "application/json",
      "X-API-KEY": apiKey,
    },
    body: JSON.stringify(payload),
  });
  const data = await resp.json().catch(() => ({}));
  if (!resp.ok) throw new Error(data?.message || `Dokter-V HTTP ${resp.status}`);
  return data;
}

async function testDokterV(config) {
  const baseUrl = String(config.dokterv_url || "").replace(/\/+$/, "");
  const apiKey = String(config.api_key || "").trim();
  if (!baseUrl || !apiKey) throw new Error("Lengkapi URL dan API Key Dokter-V.");

  const headers = { Accept: "application/json", "X-API-KEY": apiKey };
  const [manmitResp, pokResp] = await Promise.all([
    fetch(`${baseUrl}/api/v1/integrations/manmit/status`, { headers }),
    fetch(`${baseUrl}/api/v1/integrations/backoffice/pok/status`, { headers }).catch(() => null),
  ]);

  const manmitData = await manmitResp.json().catch(() => ({}));
  if (!manmitResp.ok) throw new Error(manmitData?.message || `Dokter-V HTTP ${manmitResp.status}`);

  const pokData = pokResp && pokResp.ok ? await pokResp.json().catch(() => null) : null;
  return { manmit: manmitData?.data || null, pok: pokData?.data || null };
}

chrome.runtime.onMessage.addListener((msg, _sender, sendResponse) => {
  (async () => {
    if (msg.type === "GET_TOKEN_STATUS") {
      sendResponse({ ok: true, ...(await getAllSessionStatuses()) });
      return;
    }

    if (msg.type === "TEST_DOKTERV") {
      sendResponse({ ok: true, data: await testDokterV(msg.config) });
      return;
    }

    if (msg.type === "RUN_SYNC") {
      const payload = await collectManmitPayload(msg.config, msg.scope);
      const debug = payload._debug || {};
      delete payload._debug;
      const path = msg.mode === "sync" ? "/api/v1/integrations/manmit/sync" : "/api/v1/integrations/manmit/preview";
      const data = await postToDokterV(msg.config, path, payload);
      sendResponse({ ok: true, data, debug });
      return;
    }

    if (msg.type === "RUN_POK_SYNC") {
      const payload = await collectPokPayload(msg.config);
      const path = msg.mode === "sync"
        ? "/api/v1/integrations/backoffice/pok/sync"
        : "/api/v1/integrations/backoffice/pok/preview";
      const data = await postToDokterV(msg.config, path, payload);
      sendResponse({
        ok: true,
        data,
        meta: { tahun: payload.meta?.tahun || null, as_of_date: payload.meta?.as_of_date || null },
      });
      return;
    }

    sendResponse({ ok: false, error: "Perintah tidak dikenal." });
  })().catch((err) => {
    sendResponse({ ok: false, error: err?.message || String(err) });
  });

  return true;
});
