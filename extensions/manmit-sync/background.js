// Dokter-V Manmit Sync — MV3 Service Worker
// PENTING:
// 1. JWT BPS dari manajemen-mitra.bps.go.id HANYA disimpan sementara di chrome.storage.session (memori).
// 2. JWT BPS TIDAK PERNAH dikirim ke server Dokter-V.
// 3. Komunikasi ke Dokter-V memakai API Key (spk_...) milik operator.

const MANMIT_API_BASE = "https://mitra-api.bps.go.id";
const EXT_VERSION = "1.0.0";

function decodeJwtPayload(bearerToken) {
  try {
    const raw = bearerToken.replace(/^Bearer\s+/i, "").trim();
    const parts = raw.split(".");
    if (parts.length !== 3) return null;
    const b64 = parts[1].replace(/-/g, "+").replace(/_/g, "/");
    const padded = b64 + "=".repeat((4 - (b64.length % 4)) % 4);
    return JSON.parse(atob(padded));
  } catch {
    return null;
  }
}

// Tangkap Authorization Bearer dari traffic normal tab manajemen-mitra ke mitra-api.bps.go.id
chrome.webRequest.onBeforeSendHeaders.addListener(
  (details) => {
    const headers = details.requestHeaders || [];
    for (const h of headers) {
      if (h.name.toLowerCase() === "authorization" && /^Bearer\s+/i.test(h.value || "")) {
        const claims = decodeJwtPayload(h.value);
        chrome.storage.session.set({
          manmit_jwt: h.value.trim(),
          manmit_jwt_meta: {
            captured_at: Date.now(),
            exp: claims?.exp || null,
            user: claims?.un || null,
            name: claims?.n || null,
            wilayah: claims?.w || [],
          },
        });
        break;
      }
    }
  },
  { urls: ["https://mitra-api.bps.go.id/*"] },
  ["requestHeaders"]
);

async function getSessionToken() {
  const res = await chrome.storage.session.get(["manmit_jwt", "manmit_jwt_meta"]);
  const token = res.manmit_jwt || null;
  const meta = res.manmit_jwt_meta || null;
  if (!token) return { valid: false, reason: "Belum terdeteksi token. Buka & refresh manajemen-mitra.bps.go.id dulu." };

  const nowSec = Math.floor(Date.now() / 1000);
  if (meta?.exp && nowSec >= meta.exp) {
    return { valid: false, reason: "Token Manmit kedaluwarsa. Refresh tab manajemen-mitra.bps.go.id.", meta };
  }

  return { valid: true, token, meta };
}

async function fetchManmit(path, token) {
  const resp = await fetch(`${MANMIT_API_BASE}${path}`, {
    method: "GET",
    headers: {
      accept: "*/*",
      authorization: token,
      "x-app-name": "manajemen-mitra",
    },
    credentials: "include",
  });
  if (!resp.ok) {
    throw new Error(`Manmit API ${resp.status} pada ${path}`);
  }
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

function normalizeKegiatanItem(item, sourceEndpoint) {
  return {
    kd_survei: String(item?.kd_survei ?? "").trim(),
    id_kegiatan: String(item?.id_kegiatan ?? "").trim(),
    nama_kegiatan: String(item?.nama_kegiatan ?? "").trim(),
    nama_survei: String(item?.nama_survei ?? item?.kd_survei ?? "").trim(),
    tgl_mulai: item?.tgl_mulai || null,
    tgl_selesai: item?.tgl_selesai || null,
    tgl_rek_mulai: item?.tgl_rek_mulai || null,
    tgl_rek_selesai: item?.tgl_rek_selesai || null,
    is_cocard_published: item?.is_cocard_published ?? "0",
    view_mitra: item?.view_mitra ?? "0",
    source_endpoint: sourceEndpoint,
  };
}

async function collectPayload(config, scope) {
  const session = await getSessionToken();
  if (!session.valid) throw new Error(session.reason);
  const token = session.token;

  const kdProv = String(config.kd_prov || "61").trim();
  const kdKab = String(config.kd_kab || "04").trim();
  const satkerKode = `${kdProv}${kdKab}`;

  const kegMap = new Map();
  const addKeg = (item, source) => {
    if (!item?.kd_survei || !item?.id_kegiatan || !item?.nama_kegiatan) return;
    const key = `${String(item.kd_survei).toUpperCase()}|${item.id_kegiatan}|${String(item.nama_kegiatan).toLowerCase()}`;
    if (!kegMap.has(key)) {
      kegMap.set(key, normalizeKegiatanItem(item, source));
    }
  };

  if (scope.kegiatan_aktif) {
    const res = await fetchManmit("/api/dashboard/kegiatan-aktif", token);
    for (const item of res?.data || []) {
      addKeg(item, "kegiatan-aktif");
    }
  }

  if (scope.rangkaian) {
    const surveyCodes = new Set();
    for (const k of kegMap.values()) {
      surveyCodes.add(k.kd_survei);
    }
    try {
      const s1 = await fetchManmit("/api/survei/list/1", token);
      for (const s of Array.isArray(s1) ? s1 : s1?.data || []) {
        if (s?.kd_survei) surveyCodes.add(String(s.kd_survei).trim());
      }
    } catch {
      // Lanjutkan dengan kd_survei dari kegiatan-aktif jika /survei/list/1 tidak tersedia
    }

    for (const kd of Array.from(surveyCodes).slice(0, 40)) {
      try {
        const res = await fetchManmit(
          `/api/keg/list/ks/${encodeURIComponent(kd)}/2/0/1?p=${encodeURIComponent(kdProv)}&k=${encodeURIComponent(kdKab)}`,
          token
        );
        const list = Array.isArray(res) ? res : res?.data || [];
        for (const row of list) {
          addKeg(
            {
              kd_survei: row?.kd_survei || kd,
              id_kegiatan: row?.id_kegiatan,
              nama_kegiatan: row?.nama_kegiatan || row?.nama_keg || row?.nama,
              nama_survei: row?.nama_survei || kd,
              tgl_mulai: row?.tgl_mulai,
              tgl_selesai: row?.tgl_selesai,
              tgl_rek_mulai: row?.tgl_rek_mulai,
              tgl_rek_selesai: row?.tgl_rek_selesai,
              is_cocard_published: row?.is_cocard_published,
              view_mitra: row?.view_mitra,
            },
            "keg/list/ks"
          );
        }
      } catch {
        // Skip individual survey failure without aborting full sync
      }
    }
  }

  const kegiatans = Array.from(kegMap.values());
  const pesertas = [];

  if (scope.peserta && kegiatans.length > 0) {
    for (const keg of kegiatans) {
      try {
        const list = await fetchManmit(
          `/api/mitra/listv3/${encodeURIComponent(keg.kd_survei)}/${encodeURIComponent(keg.id_kegiatan)}/${encodeURIComponent(kdProv)}/${encodeURIComponent(kdKab)}`,
          token
        );
        const rows = Array.isArray(list) ? list : list?.data || [];
        const cleaned = rows.map(stripSensitiveMitraFields).filter((r) => r.id_mitra !== "");
        if (cleaned.length > 0) {
          pesertas.push({
            kd_survei: keg.kd_survei,
            id_kegiatan: keg.id_kegiatan,
            nama_kegiatan: keg.nama_kegiatan,
            items: cleaned,
          });
        }
      } catch {
        // Skip kegiatan yang tidak punya endpoint listv3 / akses terbatas
      }
    }
  }

  return {
    satker_kode: satkerKode,
    extension_version: EXT_VERSION,
    options: {
      create_new_kegiatan_manmit: Boolean(scope.create_new_kegiatan_manmit),
    },
    kegiatans,
    pesertas,
  };
}

async function sendToDokterV(config, mode, payload) {
  const baseUrl = String(config.dokterv_url || "").replace(/\/+$/, "");
  const apiKey = String(config.api_key || "").trim();
  if (!baseUrl) throw new Error("URL Dokter-V belum diisi.");
  if (!apiKey) throw new Error("API Key Dokter-V (spk_...) belum diisi.");

  const endpoint = mode === "sync"
    ? `${baseUrl}/api/v1/integrations/manmit/sync`
    : `${baseUrl}/api/v1/integrations/manmit/preview`;

  const resp = await fetch(endpoint, {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
      Accept: "application/json",
      "X-API-KEY": apiKey,
    },
    body: JSON.stringify(payload),
  });

  const data = await resp.json().catch(() => ({}));
  if (!resp.ok) {
    throw new Error(data?.message || `Dokter-V mengembalikan HTTP ${resp.status}`);
  }
  return data;
}

async function testDokterV(config) {
  const baseUrl = String(config.dokterv_url || "").replace(/\/+$/, "");
  const apiKey = String(config.api_key || "").trim();
  if (!baseUrl || !apiKey) throw new Error("Lengkapi URL dan API Key Dokter-V.");

  const resp = await fetch(`${baseUrl}/api/v1/integrations/manmit/status`, {
    method: "GET",
    headers: {
      Accept: "application/json",
      "X-API-KEY": apiKey,
    },
  });

  const data = await resp.json().catch(() => ({}));
  if (!resp.ok) {
    throw new Error(data?.message || `Dokter-V HTTP ${resp.status}`);
  }
  return data;
}

chrome.runtime.onMessage.addListener((msg, _sender, sendResponse) => {
  (async () => {
    if (msg.type === "GET_TOKEN_STATUS") {
      sendResponse({ ok: true, ...(await getSessionToken()) });
      return;
    }

    if (msg.type === "TEST_DOKTERV") {
      const data = await testDokterV(msg.config);
      sendResponse({ ok: true, data });
      return;
    }

    if (msg.type === "RUN_SYNC") {
      const payload = await collectPayload(msg.config, msg.scope);
      const data = await sendToDokterV(msg.config, msg.mode, payload);
      sendResponse({ ok: true, data });
      return;
    }

    sendResponse({ ok: false, error: "Perintah tidak dikenal." });
  })().catch((err) => {
    sendResponse({ ok: false, error: err?.message || String(err) });
  });

  return true;
});
