// TTF の cmap（Unicode）から、書体が持つコードポイントの集合を読む（フォントの字の抜けの検査用。形式 4・12 だけ対応）。
import { readFileSync } from 'node:fs';

/**
 * @param {Buffer} buf TTF
 * @returns {Set<number>}
 */
export function readCmap(buf) {
  const tables = buf.readUInt16BE(4);
  let cmapOffset = -1;
  for (let i = 0, off = 12; i < tables; i++, off += 16) {
    if (buf.toString('latin1', off, off + 4) === 'cmap') cmapOffset = buf.readUInt32BE(off + 8);
  }
  if (cmapOffset < 0) throw new Error('cmap がありません');
  const count = buf.readUInt16BE(cmapOffset + 2);
  /** @type {Set<number>} */
  const out = new Set();
  for (let i = 0; i < count; i++) {
    const r = cmapOffset + 4 + i * 8;
    const platform = buf.readUInt16BE(r);
    const encoding = buf.readUInt16BE(r + 2);
    if (!((platform === 3 && (encoding === 1 || encoding === 10)) || platform === 0)) continue;
    const sub = cmapOffset + buf.readUInt32BE(r + 4);
    const format = buf.readUInt16BE(sub);
    if (format === 4) {
      const segX2 = buf.readUInt16BE(sub + 6);
      const ends = sub + 14;
      const starts = ends + segX2 + 2;
      for (let s = 0; s < segX2 / 2; s++) {
        const end = buf.readUInt16BE(ends + s * 2);
        const start = buf.readUInt16BE(starts + s * 2);
        for (let c = start; c <= end && c !== 0xffff; c++) out.add(c);
      }
    } else if (format === 12) {
      const groups = buf.readUInt32BE(sub + 12);
      for (let g = 0; g < groups; g++) {
        const o = sub + 16 + g * 12;
        const start = buf.readUInt32BE(o);
        const end = buf.readUInt32BE(o + 4);
        for (let c = start; c <= end; c++) out.add(c);
      }
    }
  }
  return out;
}

/** @param {string} file */
export const readCmapFile = (file) => readCmap(readFileSync(file));
