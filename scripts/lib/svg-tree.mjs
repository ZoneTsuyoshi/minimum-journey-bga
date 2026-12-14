// 最小の SVG（XML）の読み込み。revision の build/textless/html/*.html の中の機械生成の SVG だけを読むためのもので、
// 名前空間・実体参照・CDATA・コメントは扱わない。属性は二重引用符だけ。
//
// ノード: { tag, attrs: Record<string,string>, children: Node[], text: string }（text は直下の文字）。

const TOKEN = /<(\/?)([A-Za-z][\w:-]*)((?:\s+[\w:-]+\s*=\s*"[^"]*")*)\s*(\/?)>|<!--[\s\S]*?-->|<![^>]*>|([^<]+)/g;
const ATTR = /([\w:-]+)\s*=\s*"([^"]*)"/g;

/**
 * 文字列の中の最初の `<svg ...>` から、対応する `</svg>` までを読む。
 * @param {string} source
 * @returns {{ tag: string, attrs: Record<string, string>, children: any[], text: string }}
 */
export function parseSvg(source) {
  const start = source.indexOf('<svg');
  if (start < 0) throw new Error('<svg が見つかりません');
  /** @type {any[]} */
  const stack = [];
  /** @type {any} */
  let root = null;
  TOKEN.lastIndex = start;
  let m;
  while ((m = TOKEN.exec(source)) !== null) {
    if (m[5] !== undefined) {
      if (stack.length > 0) stack[stack.length - 1].text += m[5];
      continue;
    }
    if (m[2] === undefined) continue; // コメント・宣言
    if (m[1] === '/') {
      const node = stack.pop();
      if (node === undefined || node.tag !== m[2]) throw new Error(`閉じタグが合いません: ${m[2]}`);
      if (stack.length === 0) return node;
      continue;
    }
    /** @type {Record<string, string>} */
    const attrs = {};
    for (const a of m[3].matchAll(ATTR)) attrs[a[1]] = a[2];
    const node = { tag: m[2], attrs, children: [], text: '' };
    if (stack.length > 0) stack[stack.length - 1].children.push(node);
    else root ??= node;
    if (m[4] !== '/') stack.push(node);
  }
  throw new Error('</svg> が見つかりません');
}

const ATTR_ORDER = (/** @type {string} */ a, /** @type {string} */ b) => (a < b ? -1 : a > b ? 1 : 0);

/** @param {string} s */
const escapeXml = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

/**
 * ノードを文字列に戻す（属性の順は元のまま）。
 * @param {any} node
 * @returns {string}
 */
export function serialize(node) {
  const attrs = Object.entries(node.attrs).map(([k, v]) => ` ${k}="${v}"`).join('');
  if (node.children.length === 0 && node.text.trim() === '') return `<${node.tag}${attrs}/>`;
  return `<${node.tag}${attrs}>${escapeXml(node.text)}${node.children.map(serialize).join('')}</${node.tag}>`;
}

export { ATTR_ORDER };
