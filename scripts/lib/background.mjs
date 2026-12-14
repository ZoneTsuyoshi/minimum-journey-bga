// 盤面の背景（src/img/background.webp）の絵。種を固定した乱数で星空を SVG に描き、sharp で WebP にする（023 §7）。
// 写真や他人の絵は使わない。図形と乱数だけで作るので、同じ入力なら同じ絵になる。
import sharp from 'sharp';

export const BACKGROUND_SIZE = { w: 2560, h: 1440 };
const BACKGROUND_SEED = 20261214;
const BACKGROUND_QUALITY = 78;

// 所属の 5 色（地球・太陽系・天の川・乙女座・ラニアケア）
const COLOR = { earth: '#3aa5f1', solar: '#ee5739', milky: '#efc02b', virgo: '#1ec789', laniakea: '#9777fb' };

/** mulberry32（種つきの乱数。0 以上 1 未満） */
function rng(seed) {
  let s = seed >>> 0;
  return () => {
    s = (s + 0x6D2B79F5) >>> 0;
    let t = s;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

/** 背景の SVG の文字列を返す */
export function buildBackgroundSvg() {
  const { w: W, h: H } = BACKGROUND_SIZE;
  const r = rng(BACKGROUND_SEED);

  // 星: 小さい星を多く、明るい星を少なく。左下から右上への帯（天の川）に寄せる
  const band = (x, y) => {
    const d = Math.abs((y - H * 0.55) + (x - W * 0.5) * 0.42) / H;
    return Math.exp(-d * d * 14);
  };
  const stars = [];
  for (let i = 0; i < 5200; i++) {
    const x = r() * W;
    const y = r() * H;
    if (r() > 0.28 + 0.72 * band(x, y)) continue;
    const m = r();
    const rad = m < 0.82 ? 0.45 + r() * 0.5 : m < 0.97 ? 0.9 + r() * 0.7 : 1.6 + r() * 1.1;
    const op = m < 0.82 ? 0.25 + r() * 0.45 : 0.55 + r() * 0.45;
    const tint = ['#ffffff', '#dfe8ff', '#fff1d8', '#cfe0ff', '#ffe0c8'][Math.floor(r() * 5)];
    stars.push(`<circle cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" r="${rad.toFixed(2)}" fill="${tint}" opacity="${op.toFixed(2)}"/>`);
  }

  // 十字の光条つきの明るい星
  const flares = [];
  for (let i = 0; i < 26; i++) {
    const x = r() * W;
    const y = r() * H;
    const s = 5 + r() * 9;
    const op = 0.5 + r() * 0.4;
    flares.push(`<g opacity="${op.toFixed(2)}" transform="translate(${x.toFixed(0)} ${y.toFixed(0)})"><circle r="${(s * 0.9).toFixed(1)}" fill="url(#glow)"/><rect x="${-s * 1.6}" y="-0.5" width="${s * 3.2}" height="1" fill="#fff" opacity="0.7"/><rect x="-0.5" y="${-s * 1.6}" width="1" height="${s * 3.2}" fill="#fff" opacity="0.7"/><circle r="1.5" fill="#fff"/></g>`);
  }

  // 星雲: 所属の色を、帯に沿って薄く
  const clouds = [
    [COLOR.earth, 0.16, 0.74, 620, 0.5], [COLOR.laniakea, 0.36, 0.60, 560, 0.5], [COLOR.solar, 0.56, 0.47, 520, 0.42],
    [COLOR.milky, 0.72, 0.38, 430, 0.26], [COLOR.virgo, 0.90, 0.26, 520, 0.36], [COLOR.laniakea, 0.08, 0.16, 420, 0.22], [COLOR.earth, 0.95, 0.9, 480, 0.2],
  ].map(([c, x, y, rad, op]) => `<ellipse cx="${x * W}" cy="${y * H}" rx="${rad * 1.5}" ry="${rad * 0.8}" fill="${c}" opacity="${op}" transform="rotate(-23 ${x * W} ${y * H})"/>`);

  // 軌道の輪: 地球から外へ。内側から 地球・太陽系・天の川・乙女座・ラニアケア。輪の上に小さな点
  const ox = W * 0.5;
  const oy = H * 0.56;
  const rings = [[COLOR.earth, 150], [COLOR.solar, 330], [COLOR.milky, 560], [COLOR.virgo, 840], [COLOR.laniakea, 1170]].map(([c, a], i) => {
    const b = a * 0.36;
    const t = i * 1.9 + 0.6;
    const px = ox + a * Math.cos(t);
    const py = oy + b * Math.sin(t);
    return `<g transform="rotate(-14 ${ox} ${oy})"><ellipse cx="${ox}" cy="${oy}" rx="${a}" ry="${b}" fill="none" stroke="${c}" stroke-opacity="0.34" stroke-width="1.6"/><ellipse cx="${ox}" cy="${oy}" rx="${a}" ry="${b}" fill="none" stroke="${c}" stroke-opacity="0.10" stroke-width="7"/><circle cx="${px.toFixed(1)}" cy="${py.toFixed(1)}" r="5" fill="${c}" opacity="0.9"/><circle cx="${px.toFixed(1)}" cy="${py.toFixed(1)}" r="13" fill="none" stroke="${c}" stroke-opacity="0.5" stroke-width="1.2"/></g>`;
  });
  const core = `<g transform="translate(${ox} ${oy})"><circle r="60" fill="url(#halo)"/><circle r="7" fill="#dff1ff"/></g>`;

  return `<svg xmlns="http://www.w3.org/2000/svg" width="${W}" height="${H}" viewBox="0 0 ${W} ${H}">
<defs>
  <linearGradient id="base" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#0a0f22"/><stop offset="0.55" stop-color="#070a16"/><stop offset="1" stop-color="#0d0914"/></linearGradient>
  <radialGradient id="glow"><stop offset="0" stop-color="#fff" stop-opacity="0.9"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></radialGradient>
  <radialGradient id="halo"><stop offset="0.4" stop-color="${COLOR.earth}" stop-opacity="0.22"/><stop offset="1" stop-color="${COLOR.earth}" stop-opacity="0"/></radialGradient>
  <radialGradient id="vig" cx="0.5" cy="0.45" r="0.75"><stop offset="0.55" stop-color="#000" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity="0.6"/></radialGradient>
  <filter id="neb" x="-20%" y="-20%" width="140%" height="140%">
    <feGaussianBlur stdDeviation="110" result="b"/>
    <feTurbulence type="fractalNoise" baseFrequency="0.0028 0.0046" numOctaves="5" seed="7" result="n"/>
    <feColorMatrix in="n" type="matrix" values="0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  2.6 0 0 0 -0.95" result="m"/>
    <feComposite in="b" in2="m" operator="in" result="c"/>
    <feGaussianBlur in="c" stdDeviation="5"/>
  </filter>
  <filter id="dust" x="0" y="0" width="100%" height="100%">
    <feTurbulence type="fractalNoise" baseFrequency="0.0016 0.0032" numOctaves="4" seed="21" result="n"/>
    <feColorMatrix in="n" type="matrix" values="0 0 0 0 0.02  0 0 0 0 0.02  0 0 0 0 0.05  0 0 3.2 0 -1.45"/>
    <feGaussianBlur stdDeviation="14"/>
  </filter>
</defs>
<rect width="${W}" height="${H}" fill="url(#base)"/>
<g filter="url(#neb)">${clouds.join('')}</g>
<g>${stars.join('')}</g>
<rect width="${W}" height="${H}" filter="url(#dust)" opacity="0.9"/>
<g>${flares.join('')}</g>
${rings.join('')}${core}
<rect width="${W}" height="${H}" fill="url(#vig)"/>
<rect width="${W}" height="${H}" fill="#05070f" opacity="0.22"/>
</svg>`;
}

/** 背景の WebP を作って outFile に書く */
export async function writeBackground(outFile) {
  await sharp(Buffer.from(buildBackgroundSvg())).webp({ quality: BACKGROUND_QUALITY, effort: 6 }).toFile(outFile);
}
