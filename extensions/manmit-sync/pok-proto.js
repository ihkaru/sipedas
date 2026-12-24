// Zero-dependency protobuf decoder for Backoffice BPS ReportpokService/GetReportPOK.
// Verified 1:1 against Report POK Excel export (1,217 nodes = 501 parent + 716 detail items).

(function (root) {
  const utf8Decoder = new TextDecoder("utf-8");

  function readVarint(buf, pos) {
    let shift = 0;
    let val = 0;
    let i = pos;
    while (i < buf.length) {
      const b = buf[i++];
      val += (b & 0x7f) * Math.pow(2, shift);
      if ((b & 0x80) === 0) return [val, i];
      shift += 7;
    }
    throw new Error("Truncated varint");
  }

  function decodeFields(buf) {
    const view = new DataView(buf.buffer, buf.byteOffset, buf.byteLength);
    const fields = [];
    let i = 0;
    while (i < buf.length) {
      const [tag, next] = readVarint(buf, i);
      i = next;
      const fnum = Math.floor(tag / 8);
      const wtype = tag & 7;
      if (fnum === 0 || fnum > 10000) break;

      if (wtype === 0) {
        const [v, next2] = readVarint(buf, i);
        i = next2;
        fields.push([fnum, "v", v]);
      } else if (wtype === 1) {
        if (i + 8 > buf.length) break;
        const d = view.getFloat64(i, true);
        i += 8;
        fields.push([fnum, "d", d]);
      } else if (wtype === 2) {
        const [len, next2] = readVarint(buf, i);
        i = next2;
        if (i + len > buf.length) break;
        fields.push([fnum, "b", buf.subarray(i, i + len)]);
        i += len;
      } else if (wtype === 5) {
        if (i + 4 > buf.length) break;
        const f = view.getFloat32(i, true);
        i += 4;
        fields.push([fnum, "f", f]);
      } else {
        break;
      }
    }
    return fields;
  }

  function unframeIfNeeded(uint8) {
    if (uint8.length >= 5 && uint8[0] === 0) {
      const view = new DataView(uint8.buffer, uint8.byteOffset, uint8.byteLength);
      const len = view.getUint32(1, false);
      if (len === uint8.length - 5) {
        return uint8.subarray(5, 5 + len);
      }
    }
    return uint8;
  }

  // BPS nullable wrapper message: f1=null, f2=double, f3=string, f4=bool
  function unwrapScalar(buf) {
    if (!buf || buf.length === 0) return null;
    const fs = decodeFields(buf);
    if (fs.length === 0) return null;
    const [fn, wt, val] = fs[0];
    if (fn === 2 && wt === "d") return Number.isFinite(val) ? val : 0;
    if (fn === 3 && wt === "b") return utf8Decoder.decode(val);
    if (fn === 4 && wt === "v") return Boolean(val);
    if (fn === 1 && wt === "v") return null;
    return null;
  }

  function parseNamedPair(buf) {
    const fs = decodeFields(buf);
    let nama = null;
    let kode = null;
    for (const [fn, wt, val] of fs) {
      if (wt !== "b") continue;
      if (fn === 1) nama = unwrapScalar(val);
      if (fn === 2) kode = unwrapScalar(val);
    }
    return { nama, kode };
  }

  function extractVolumeLabel(childBuf) {
    const fs = decodeFields(childBuf);
    for (const [fn, wt, val] of fs) {
      if (fn === 3 && wt === "b") {
        return utf8Decoder.decode(val).trim();
      }
    }
    return null;
  }

  function decodePokResponse(arrayBufferOrBytes) {
    const raw = arrayBufferOrBytes instanceof Uint8Array
      ? arrayBufferOrBytes
      : new Uint8Array(arrayBufferOrBytes);
    const payload = unframeIfNeeded(raw);
    const top = decodeFields(payload);

    let errBuf = null;
    let bodyBuf = null;
    for (const [fn, wt, val] of top) {
      if (fn === 1 && wt === "b") errBuf = val;
      if (fn === 2 && wt === "b") bodyBuf = val;
    }

    if (errBuf && !bodyBuf) {
      const msg = unwrapScalar(errBuf) || utf8Decoder.decode(errBuf);
      throw new Error(`Backoffice POK error: ${msg}`);
    }
    if (!bodyBuf) {
      throw new Error("Response GetReportPOK kosong atau format tidak dikenal.");
    }

    const body = decodeFields(bodyBuf);
    const meta = {
      mode: "organisasi",
      tahun: null,
      server_generated_at: null,
      as_of_date: null,
      satker_nama: null,
      satker_kode_kppn: null,
      organisasi_nama: null,
      organisasi_kode: null,
      total_pagu_reported: 0,
      judul: null,
      nodes_count: 0,
    };
    const programNodes = [];

    for (const [fn, wt, val] of body) {
      if (wt !== "b") continue;
      if (fn === 1) meta.mode = unwrapScalar(val) || "organisasi";
      else if (fn === 2) meta.tahun = Math.round(Number(unwrapScalar(val) || 0));
      else if (fn === 3) {
        const ts = unwrapScalar(val);
        meta.server_generated_at = ts;
        if (typeof ts === "string" && /^\d{4}-\d{2}-\d{2}/.test(ts)) {
          meta.as_of_date = ts.slice(0, 10);
        }
      } else if (fn === 4) {
        const pair = parseNamedPair(val);
        meta.satker_nama = pair.nama;
        meta.satker_kode_kppn = pair.kode;
      } else if (fn === 5) {
        const pair = parseNamedPair(val);
        meta.organisasi_nama = pair.nama;
        meta.organisasi_kode = pair.kode;
      } else if (fn === 10) {
        meta.total_pagu_reported = Number(unwrapScalar(val) || 0);
      } else if (fn === 11) {
        meta.judul = unwrapScalar(val);
      } else if (fn === 12) {
        for (const [cfn, cwt, cval] of decodeFields(val)) {
          if (cfn === 1 && cwt === "b") programNodes.push(cval);
        }
      }
    }

    const levelKeys = ["program", "kegiatan", "kro", "ro", "komponen", "subkomponen", "akun"];
    const items = [];
    let nodesCount = 0;

    function walk(nodeBuf, depth, hierarchy) {
      nodesCount++;
      const fs = decodeFields(nodeBuf);
      let id = null;
      let kode = null;
      let uraian = null;
      let f4 = 0; // Pagu Awal
      let f5 = 0; // Pagu (efektif)
      let f6 = 0; // Booked
      let f7 = 0; // Realisasi
      let f8 = 0; // Self Blocking
      let f9 = 0; // Sisa
      let f11 = 0; // Harga satuan (depth 7)
      let f12 = null; // Kode IB (depth 7)
      const children = [];

      for (const [fn, wt, val] of fs) {
        if (fn === 10 && wt === "b") {
          children.push(val);
        } else if (wt === "b") {
          const scalar = unwrapScalar(val);
          if (fn === 1) id = scalar !== null ? String(scalar) : null;
          else if (fn === 2) kode = scalar !== null ? String(scalar).trim() : null;
          else if (fn === 3) uraian = scalar !== null ? String(scalar).trim() : "";
          else if (fn === 4) f4 = Number(scalar || 0);
          else if (fn === 5) f5 = Number(scalar || 0);
          else if (fn === 6) f6 = Number(scalar || 0);
          else if (fn === 7) f7 = Number(scalar || 0);
          else if (fn === 8) f8 = Number(scalar || 0);
          else if (fn === 9) f9 = Number(scalar || 0);
          else if (fn === 11) f11 = Number(scalar || 0);
          else if (fn === 12) f12 = scalar !== null ? String(scalar).trim() : null;
        }
      }

      if (depth === 7) {
        const volumeLabel = children.length > 0 ? extractVolumeLabel(children[0]) : null;
        items.push({
          ...hierarchy,
          nomor_urut: id,
          kode_pok: kode || "",
          uraian: uraian || "-",
          kode_ib: f12,
          volume_label: volumeLabel,
          harga_satuan: f11,
          pagu_awal: f4,
          pagu: f5,
          self_blocking: f8,
          booked: f6,
          realisasi: f7,
          sisa: f9,
        });
        return;
      }

      const nextHierarchy = { ...hierarchy };
      if (depth < levelKeys.length) {
        const k = levelKeys[depth];
        nextHierarchy[`kode_${k}`] = kode;
        nextHierarchy[`uraian_${k}`] = uraian;
      }

      for (const ch of children) {
        walk(ch, depth + 1, nextHierarchy);
      }
    }

    for (const p of programNodes) {
      walk(p, 0, {});
    }

    meta.nodes_count = nodesCount;
    return { meta, items };
  }

  function extractPokRequestMeta(arrayBufferOrBytes) {
    try {
      const raw = arrayBufferOrBytes instanceof Uint8Array
        ? arrayBufferOrBytes
        : new Uint8Array(arrayBufferOrBytes);
      const payload = unframeIfNeeded(raw);
      const fs = decodeFields(payload);
      let mode = null;
      let asOfDate = null;
      for (const [fn, wt, val] of fs) {
        if (wt !== "b") continue;
        if (fn === 1) mode = unwrapScalar(val);
        else if (fn === 2) {
          const s = unwrapScalar(val);
          if (typeof s === "string" && /^\d{4}-\d{2}-\d{2}/.test(s)) {
            asOfDate = s.slice(0, 10);
          }
        }
      }
      return {
        mode: mode || null,
        as_of_date: asOfDate || null,
      };
    } catch {
      return { mode: null, as_of_date: null };
    }
  }

  function decodeJwtPayload(bearerToken) {
    try {
      const raw = String(bearerToken || "").replace(/^Bearer\s+/i, "").trim();
      const parts = raw.split(".");
      if (parts.length !== 3) return null;
      const b64 = parts[1].replace(/-/g, "+").replace(/_/g, "/");
      const padded = b64 + "=".repeat((4 - (b64.length % 4)) % 4);
      return JSON.parse(atob(padded));
    } catch {
      return null;
    }
  }

  const api = { decodePokResponse, extractPokRequestMeta, unframeIfNeeded, decodeJwtPayload };
  if (typeof module !== "undefined" && module.exports) {
    module.exports = api;
  } else {
    root.PokProto = api;
  }
})(typeof globalThis !== "undefined" ? globalThis : this);
