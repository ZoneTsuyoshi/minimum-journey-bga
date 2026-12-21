// BGA の API を模して Game.js をブラウザで表示するプレビュー（実行方法は README.md）。
// URL の引数: fixture（固定データの名前）、theme（light / dark）、spectator=1、animations=1、touch=0/1、lang=pseudo（擬似言語。019 §10.2）/ lang=ja（docs/publishing/card-text-ja.csv の和文。プレビューだけ）

/** この幅（px）未満をモバイル表示にする。BGA の実際の境目は未確認なのでここで仮置きしている */
const MOBILE_MAX_WIDTH = 980;

const params = new URLSearchParams(location.search);
const fixtureName = params.get('fixture') ?? '4p-prep-late';
const theme = params.get('theme') === 'dark' ? 'dark' : 'light';
const spectator = params.get('spectator') === '1';
const animations = params.get('animations') === '1';
// automata=noelement: AI のパネルで getElement が使えないときの代わりの形（020 §6-6）を確かめる
const automataNoElement = params.get('automata') === 'noelement';

const root = document.documentElement;
root.dataset.theme = theme;

/**
 * 擬似言語（ストレステスト）: 英文の各語の末尾に同じ字を足して、長さを 1.4 倍にする。[Token]・${変数}・HTML タグは変えない。
 * 実際の BGA には無い（プレビューだけ）。
 * @param {string} text
 */
const pseudo = (text) => text.replace(/\[\w+\]|\$\{\w+\}|<[^>]*>|[A-Za-z]+/g, (m) => (/^[A-Za-z]+$/.test(m) ? m + m.slice(-1).repeat(Math.ceil(m.length * 1.4) - m.length) : m));
const isPseudo = params.get('lang') === 'pseudo';
const isJa = params.get('lang') === 'ja';
if (isPseudo) {
  root.lang = 'en-x-pseudo';
}
if (isJa) {
  root.lang = 'ja'; // 019 §4.4 の :lang(ja) の和文の折り返しが効く
}

/** CSV（RFC 4180 の簡易版。引用符・改行入りの欄に対応）を行の配列にする @param {string} text */
function parseCsv(text) {
  /** @type {string[][]} */
  const rows = [];
  let row = [];
  let field = '';
  let quoted = false;
  for (let i = 0; i < text.length; i++) {
    const c = text[i];
    if (quoted) {
      if (c === '"' && text[i + 1] === '"') {
        field += '"';
        i++;
      } else if (c === '"') {
        quoted = false;
      } else {
        field += c;
      }
    } else if (c === '"') {
      quoted = true;
    } else if (c === ',') {
      row.push(field);
      field = '';
    } else if (c === '\n' || c === '\r') {
      if (c === '\r' && text[i + 1] === '\n') i++;
      row.push(field);
      rows.push(row);
      row = [];
      field = '';
    } else {
      field += c;
    }
  }
  if (field !== '' || row.length > 0) {
    row.push(field);
    rows.push(row);
  }
  return rows;
}
/** 英文 → 和文（カード名・効果文・フレーバー。CSV に無い文字列は英語のまま） @type {Map<string, string>} */
const jaMap = new Map();
if (isJa) {
  const response = await fetch('/docs/publishing/card-text-ja.csv');
  if (!response.ok) {
    throw new Error(`card-text-ja.csv を読めません（${response.status}）`);
  }
  for (const [, , en, ja] of parseCsv(await response.text()).slice(1)) {
    if (en !== undefined && ja !== undefined && ja !== '') {
      jaMap.set(en, ja);
    }
  }
}
/** @param {string} text */
const toJa = (text) => jaMap.get(text) ?? text;

/** @param {unknown} error */
function showError(error) {
  const message = error instanceof Error ? `${error.message}\n${error.stack ?? ''}` : String(error);
  const bar = /** @type {HTMLElement} */ (document.getElementById('pv-error'));
  bar.hidden = false;
  bar.textContent += `${message}\n`;
  root.dataset.error = `${root.dataset.error ?? ''}${message}\n`;
}
window.addEventListener('error', (event) => showError(event.error ?? event.message));
window.addEventListener('unhandledrejection', (event) => showError(event.reason));

/** @param {string} text */
const escapeHtml = (text) => text.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c] ?? c);

// ---- body のクラス（BGA と同じ名前）----
const touchParam = params.get('touch');
const isTouch = touchParam === null ? navigator.maxTouchPoints > 0 || 'ontouchstart' in window : touchParam === '1';
function updateBodyClasses() {
  const mobile = window.innerWidth < MOBILE_MAX_WIDTH;
  document.body.classList.toggle('mobile_version', mobile);
  document.body.classList.toggle('desktop_version', !mobile);
  document.body.classList.toggle('touch-device', isTouch);
  document.body.classList.toggle('notouch-device', !isTouch);
}
updateBodyClasses();
window.addEventListener('resize', updateBodyClasses);

// ---- グローバル（BGA が提供するもの）----
Object.assign(window, {
  _: (/** @type {string} */ text) => (isPseudo ? pseudo(text) : isJa ? toJa(text) : text),
  importEsmLib: (/** @type {string} */ name, /** @type {string} */ version) =>
    import(/* @vite-ignore */ `https://x.boardgamearena.net/data/game-libs/${name}/${version}/dist/${name}.esm.js`),
});

/** @type {{ me: number, players: Record<string, { name: string, color: string }>, state: { name: string, active: boolean, args: any, actplayer?: number } | null, replay?: { name: string, args: any }[] }} */
let meta;
/** @type {Record<string, any>} */
const registered = {};
/** 検査用: 状態のハンドラ（onLeavingState を検査から呼ぶ） */
window.__mjStates = registered;
/** @type {{ name: string, args: unknown }[]} */
const actions = [];
/** @type {any[]} */
window.__mjActions = actions;

/** @param {number | string} id */
function playerNameHtml(id) {
  const p = meta.players[String(id)] ?? automata.get(Number(id));
  return p === undefined ? String(id) : `<span class="pv-player-name" style="font-weight:bold;color:#${p.color}">${escapeHtml(p.name)}</span>`;
}

/** addAutomataPlayerPanel で足した AI のパネル（ID => 名前と色）。公式と同じ引数 @type {Map<number, { name: string, color: string }>} */
const automata = new Map();

const titleEl = /** @type {HTMLElement} */ (document.getElementById('pv-title'));
const buttonsEl = /** @type {HTMLElement} */ (document.getElementById('pv-buttons'));
const gameArea = /** @type {HTMLElement} */ (document.getElementById('pv-gamearea'));
const panelsEl = /** @type {HTMLElement} */ (document.getElementById('pv-panels'));

const bga = {
  states: {
    register(/** @type {string} */ name, /** @type {any} */ handler) {
      registered[name] = handler;
    },
  },
  gameArea: {
    getElement: () => gameArea,
    addLastTurnBanner(/** @type {string} */ message) {
      this.removeLastTurnBanner();
      const banner = document.createElement('div');
      banner.id = 'pv-lastturn';
      banner.className = 'pv-lastturn';
      banner.textContent = message;
      gameArea.insertAdjacentElement('afterbegin', banner);
    },
    removeLastTurnBanner() {
      document.getElementById('pv-lastturn')?.remove();
    },
  },
  players: {
    getCurrentPlayerId: () => (spectator ? 9999999 : meta.me),
    isCurrentPlayerSpectator: () => spectator,
    getFormattedPlayerName: (/** @type {number} */ id) => playerNameHtml(id),
    getPlayerAvatarUrl: () => 'data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 1 1%22%3E%3Crect width=%221%22 height=%221%22 fill=%22%23888%22/%3E%3C/svg%3E',
  },
  playerPanels: {
    getElement: (/** @type {number} */ id) => /** @type {HTMLElement} */ (automataNoElement && automata.has(id) ? undefined : document.getElementById(`pv-panel-body-${id}`)),
    // 公式: addAutomataPlayerPanel(id, name, { color（既定は黒）, iconClass, score（省略は '-'） })
    addAutomataPlayerPanel(/** @type {number} */ id, /** @type {string} */ name, /** @type {{ color?: string, iconClass?: string, score?: number }} */ options = {}) {
      automata.set(id, { name, color: options.color ?? '000000' });
      panelsEl.insertAdjacentHTML('beforeend', `<div class="pv-panel" id="pv-panel-${id}">
        <div class="pv-panel-name"><span class="pv-avatar ${escapeHtml(options.iconClass ?? '')}"></span>${playerNameHtml(id)} <span class="pv-score">${options.score ?? '-'}</span></div>
        <div id="pv-panel-body-${id}" class="pv-panel-body"></div>
      </div>`);
    },
  },
  statusBar: {
    setTitle(/** @type {string} */ text) {
      const others = Object.keys(meta.players).map(Number).filter((id) => id !== meta.me);
      const actId = meta.state?.actplayer ?? (meta.state?.active === true ? meta.me : (others[0] ?? meta.me));
      const you = `<span style="font-weight:bold;color:#${meta.players[String(meta.me)]?.color ?? '000'}">You</span>`;
      titleEl.innerHTML = text.replaceAll('${you}', you).replaceAll('${actplayer}', playerNameHtml(actId));
    },
    addActionButton(
      /** @type {string} */ label,
      /** @type {(event: Event) => unknown} */ callback,
      /** @type {{ color?: string, disabled?: boolean, tooltip?: string, id?: string }} */ options = {},
    ) {
      const color = options.color ?? 'primary';
      const button = document.createElement('button');
      button.type = 'button';
      button.className = `pv-button pv-button-${color}`;
      button.innerHTML = label;
      if (options.id !== undefined) {
        button.id = options.id;
      }
      if (options.tooltip !== undefined) {
        button.dataset.pvTooltip = options.tooltip; // BGA の実物のツールチップは模さない。title は使わない（014 §3）
      }
      if (options.disabled === true) {
        button.disabled = true;
        button.classList.add('pv-disabled');
      }
      button.addEventListener('click', (event) => {
        Promise.resolve()
          .then(() => callback(event))
          .catch(showError);
      });
      buttonsEl.appendChild(button);
      return button;
    },
    removeActionButtons() {
      buttonsEl.replaceChildren();
    },
  },
  actions: {
    performAction(/** @type {string} */ name, /** @type {unknown} */ args = {}) {
      console.log('performAction', name, args);
      actions.push({ name, args });
      return Promise.resolve();
    },
  },
  notifications: { setupPromiseNotifications() {} },
  images: {
    getImgUrl: (/** @type {string} */ file) => `/src/img/${file}`,
    dontPreloadImages() {},
    // サブフォルダの画像を先に読む（実物は BGA が行う）。プレビューではふつうの Image で読む
    preloadImages(/** @type {string[]} */ files) {
      for (const file of files) {
        new Image().src = `/src/img/${file}`;
      }
    },
  },
  gameui: {
    bgaAnimationsActive: () => animations,
    // 実際のツールチップは BGA の部品。プレビューでは模さず、文を data 属性に控えるだけ（title は使わない。014 §3）
    removeTooltip(/** @type {string} */ id) {
      delete document.getElementById(id)?.dataset.pvTooltip;
    },
    addTooltip(/** @type {string} */ id, /** @type {string} */ help) {
      const element = document.getElementById(id);
      if (element === null) {
        throw new Error(`addTooltip: id=${id} の要素がありません`);
      }
      element.dataset.pvTooltip = help;
    },
  },
};

async function main() {
  if (!/^[\w-]+$/.test(fixtureName)) {
    throw new Error(`fixture の名前が不正です: ${fixtureName}`);
  }
  const response = await fetch(`/scripts/preview/fixtures/${fixtureName}.json`);
  if (!response.ok) {
    throw new Error(`固定データを読めません: ${fixtureName}（${response.status}）`);
  }
  const fixture = await response.json();
  meta = fixture.preview;
  const gamedatas = fixture.gamedatas;
  if (gamedatas.cardInfo === undefined) {
    // ABYSS を使うゲームは、ABYSS の 56 種と ABYSS 用の項目を含む cardInfo（build-card-info.mjs が CardInfoView から作る。022 I-62）
    const file = gamedatas.options?.abyss === true ? 'card-info-abyss.json' : 'card-info.json';
    gamedatas.cardInfo = await (await fetch(`/scripts/preview/fixtures/${file}`)).json();
  }
  if (isPseudo || isJa) {
    const convert = isJa ? toJa : pseudo;
    // サーバーが翻訳して渡す文字列（名前・効果文・フレーバー）も擬似言語・和文にする
    for (const info of Object.values(/** @type {Record<string, any>} */ (gamedatas.cardInfo))) {
      info.name = convert(info.name);
      info.flavor = Array.isArray(info.flavor) ? info.flavor.map(convert) : info.flavor === null ? null : convert(info.flavor);
      for (const effect of info.effects) {
        effect.text = convert(effect.text);
      }
    }
  }
  const state = meta.state;
  if (state !== null) {
    // Game.setup が gamedatas.gamestate.args.chosen を読む
    gamedatas.gamestate = { name: state.name, args: state.args };
  }

  // プレイヤーパネル: 自分を先頭に、席順で続ける（観戦者は席順のまま）
  // AI のパネルは Game.setup が addAutomataPlayerPanel で足す（いつも最後）
  const order = /** @type {number[]} */ (gamedatas.playerOrder).filter((id) => id >= 0);
  const myIndex = order.indexOf(meta.me);
  const panelOrder = spectator || myIndex < 0 ? order : [...order.slice(myIndex), ...order.slice(0, myIndex)];
  for (const id of panelOrder) {
    panelsEl.insertAdjacentHTML('beforeend', `<div class="pv-panel" id="pv-panel-${id}">
      <div class="pv-panel-name">${playerNameHtml(id)}</div>
      <div id="pv-panel-body-${id}" class="pv-panel-body"></div>
    </div>`);
  }

  const { Game } = await import('/src/modules/js/Game.js');
  const game = new Game(bga);
  game.setup(gamedatas);
  for (const { name, args } of meta.replay ?? []) {
    await game[`notif_${name}`]?.(args);
  }
  if (state !== null) {
    const handler = registered[state.name];
    if (handler === undefined) {
      throw new Error(`状態 ${state.name} は登録されていません`);
    }
    const active = !spectator && state.active;
    await handler.onEnteringState(state.args, active);
  }
  window.__mjGame = game;

  await document.fonts.ready;
  await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
  root.dataset.ready = '1';
}

main().catch(showError);
