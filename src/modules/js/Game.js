/**
 * MINIMUM JOURNEY のクライアント（骨格。I-04）。
 * 盤面の表示は I-08。ここでは状態ごとのステータスバーの文言とボタン、ラウンド・プレイヤーの簡易表示だけを持つ。
 * 状態クラスはサーバー側の状態クラス名（PHP の States/ のクラス名）で登録する。
 */

/**
 * 自分の山札を押して選べるようにする部品（013 §2.5）。クラスとクリック処理は unbind で必ず外す（二重登録しない）。
 * 山札のカードは cardNo を持たない（裏向き）ので、拡大表示（setupZoom）はもともと山札のタップを横取りしない。
 */
class DeckPress {
    /**
     * @param {Game} game
     * @param {Bga} bga
     */
    constructor(game, bga) {
        this.game = game;
        this.bga = bga;
        /** @type {{ element: HTMLElement, handler: () => void } | null} */
        this.bound = null;
    }

    /**
     * 山札を押せる状態にする。すでに付けていれば先に外す。観戦者には付けない。
     *
     * @param {() => void} onPress
     * @param {boolean} selected 選び済み（見た目を変え、押しても何もしない）
     */
    bind(onPress, selected) {
        this.unbind();
        if (this.bga.players.isCurrentPlayerSpectator()) {
            return;
        }
        const me = int(this.bga.players.getCurrentPlayerId());
        const element = this.game.areas[me]?.deck.getElement();
        if (element === undefined) {
            return;
        }
        const handler = () => {
            if (!selected) {
                onPress();
            }
        };
        element.classList.add('mj-selectable');
        element.classList.toggle('mj-selected', selected);
        element.addEventListener('click', handler);
        this.bound = { element, handler };
    }

    unbind() {
        if (this.bound !== null) {
            this.bound.element.removeEventListener('click', this.bound.handler);
            this.bound.element.classList.remove('mj-selectable', 'mj-selected');
            this.bound = null;
        }
    }
}

/**
 * 準備フェイズのドロー／ストップ選択（状態 21）。全員が選び終えるまで何度でも変更できる（006 §4.3、009 §9.1）。
 */
class PrepChoice {
    /**
     * @param {Game} game
     * @param {Bga} bga
     */
    constructor(game, bga) {
        this.game = game;
        this.bga = bga;
        /** @type {string | null} */
        this.myChoice = null;
        this.canDraw = true;
        /** @type {{ player_id: number, choice?: string | null, reason?: string }[]} */
        this.forced = [];
        this.deckPress = new DeckPress(game, bga);
        /** この状態にいる間だけ true（遅れて返ってきた返事で、次の状態の画面を触らないための印。I-84） */
        this.inState = false;
    }

    /**
     * 自分が強制されているときの理由つきの文言（作者指示 2026-10-19）。強制されていなければ null。
     *
     * @returns {string | null}
     */
    forcedTitle() {
        const me = int(this.bga.players.getCurrentPlayerId());
        const entry = this.forced.find((f) => int(f.player_id) === me);
        if (entry === undefined) {
            return null;
        }
        switch (entry.reason) {
            case 'bigBang':
                return _('${you} must Draw (${card})').replace('${card}', this.game.cardNameOf(CARD_TYPE_ID.bigBangSeed));
            case 'memoryAlbum':
                return _('${you} must Draw (${card})').replace('${card}', this.game.cardNameOf(CARD_TYPE_ID.memoryAlbum));
            case 'safetyDevice':
                return _('${you} must Stop (${card})').replace('${card}', this.game.cardNameOf(CARD_TYPE_ID.safetyLock));
            default:
                return _('${you} have no cards left in your deck and must Stop');
        }
    }

    /**
     * @param {{ selectors?: number[], chosen?: number[], forced?: { player_id: number, choice?: string | null, reason?: string }[], _private?: { myChoice?: string | null, canDraw?: boolean } }} args
     * @param {boolean} isCurrentPlayerActive
     */
    onEnteringState(args, isCurrentPlayerActive) {
        this.inState = true;
        this.myChoice = args._private?.myChoice ?? null;
        this.canDraw = args._private?.canDraw ?? true;
        this.forced = args.forced ?? [];
        this.onPlayerActivationChange(args, isCurrentPlayerActive);
    }

    /**
     * @param {unknown} _args
     * @param {boolean} _isCurrentPlayerActive
     */
    onLeavingState(_args, _isCurrentPlayerActive) {
        this.inState = false;
        this.deckPress.unbind();
    }

    /**
     * 選び終えた人は非アクティブになる。その間も、本人は選択を変更できる（006 §4.3）。
     *
     * @param {unknown} _args
     * @param {boolean} isCurrentPlayerActive
     */
    onPlayerActivationChange(_args, isCurrentPlayerActive) {
        if (!isCurrentPlayerActive && this.myChoice === null) {
            this.deckPress.unbind();
            // 選択者ではない（自動で確定した）人には、確定した理由を出す
            this.bga.statusBar.setTitle(this.forcedTitle() ?? _('Other players must choose: Draw or Stop'));
            return;
        }
        if (this.myChoice === null) {
            this.bga.statusBar.setTitle(_('${you} must choose: Draw or Stop'));
        } else {
            this.bga.statusBar.setTitle(
                this.myChoice === 'draw'
                    ? _('You chose Draw. You can change your choice until everyone has chosen')
                    : _('You chose Stop. You can change your choice until everyone has chosen'),
            );
        }
        this.bga.statusBar.removeActionButtons();
        this.addChoiceButton('draw', _('Draw'), 'primary', !this.canDraw);
        this.addChoiceButton('stop', _('Stop'), 'alert', false);
        if (this.canDraw) {
            this.deckPress.bind(() => this.choose('draw'), this.myChoice === 'draw');
        } else {
            this.deckPress.unbind();
        }
    }

    /**
     * ボタンと山札の両方から呼ぶ。
     *
     * @param {'draw' | 'stop'} choice
     */
    async choose(choice) {
        try {
            await this.bga.actions.performAction('actSelectPrep', { choice }, { checkAction: false });
        } catch {
            return; // 失敗は BGA が表示する。ここでは何も足さない（unhandled にしない）
        }
        if (!this.inState) {
            return; // 返事が来る前に状態が移った（確定後に届いた変更はサーバーが無視する。006 §4.4）。次の状態の画面を触らない
        }
        this.myChoice = choice;
        this.onPlayerActivationChange({}, false);
    }

    /**
     * 色は常に同じ（Draw は青、Stop は赤）。選び済みの方は「✓」つきの灰にする。
     *
     * @param {'draw' | 'stop'} choice
     * @param {string} label
     * @param {'primary' | 'alert'} color
     * @param {boolean} unavailable
     */
    addChoiceButton(choice, label, color, unavailable) {
        const chosen = this.myChoice === choice;
        this.bga.statusBar.addActionButton(
            chosen ? `✓ ${label}` : label,
            () => this.choose(choice),
            {
                color,
                disabled: chosen || unavailable,
                tooltip: unavailable ? _('You have no cards left in your deck') : undefined,
            },
        );
    }
}

/**
 * 049 時間停止装置の後選び（状態 23）。他プレイヤーの選択の開示後に選ぶ。押した時点で確定する。
 */
class PrepChoiceLate {
    /**
     * @param {Game} game
     * @param {Bga} bga
     * @param {boolean} [multi] 後選びが 2 人以上の状態 28（多重アクティブ。本人の `_private.canDraw`。選んだ後は他の人を待つ）
     */
    constructor(game, bga, multi = false) {
        this.game = game;
        this.bga = bga;
        this.multi = multi;
        this.deckPress = new DeckPress(game, bga);
        /** @type {{ canDraw?: boolean, _private?: { canDraw?: boolean } }} */
        this.args = {};
        /** @type {'draw' | 'stop' | null} 状態 28 で、自分が選んだもの */
        this.myChoice = null;
    }

    /**
     * @param {{ canDraw?: boolean, _private?: { canDraw?: boolean } }} args
     * @param {boolean} isCurrentPlayerActive
     */
    onEnteringState(args, isCurrentPlayerActive) {
        this.args = args;
        this.myChoice = null;
        this.render(isCurrentPlayerActive);
    }

    /**
     * 状態 28 は、入った直後は本人がまだアクティブでないことがあり、選んだ後は非アクティブになる。
     *
     * @param {unknown} _args
     * @param {boolean} isCurrentPlayerActive
     */
    onPlayerActivationChange(_args, isCurrentPlayerActive) {
        if (this.multi) {
            this.render(isCurrentPlayerActive);
        }
    }

    /** @param {boolean} isCurrentPlayerActive */
    render(isCurrentPlayerActive) {
        const args = this.args;
        this.bga.statusBar.removeActionButtons();
        if (this.multi && this.myChoice !== null) {
            this.deckPress.unbind();
            this.bga.statusBar.setTitle(this.myChoice === 'draw' ? _('You chose Draw. Waiting for the other players') : _('You chose Stop. Waiting for the other players'));
            return;
        }
        if (this.multi && !isCurrentPlayerActive) {
            this.deckPress.unbind();
            this.bga.statusBar.setTitle(_('Other players must choose: Draw or Stop'));
            return;
        }
        this.bga.statusBar.setTitle(
            isCurrentPlayerActive ? _('${you} must choose: Draw or Stop') : _('${actplayer} must choose: Draw or Stop'),
        );
        this.deckPress.unbind();
        if (isCurrentPlayerActive) {
            const canDraw = (args._private?.canDraw ?? args.canDraw) !== false;
            this.bga.statusBar.addActionButton(
                _('Draw'),
                () => this.draw(),
                { color: 'primary', disabled: !canDraw, tooltip: canDraw ? undefined : _('You have no cards left in your deck') },
            );
            this.bga.statusBar.addActionButton(
                _('Stop'),
                () => this.choose('stop'),
                { color: 'alert' },
            );
            if (canDraw) {
                this.deckPress.bind(() => this.draw(), false);
            }
        }
    }

    /** ボタンと山札の両方から呼ぶ。 */
    draw() {
        return this.choose('draw');
    }

    /**
     * 押した時点で確定する。状態 28 は、選んだ後に他の人を待つ文にする（状態 23 は次の状態へ進む）。
     *
     * @param {'draw' | 'stop'} choice
     */
    async choose(choice) {
        await this.bga.actions.performAction('actSelectPrepLate', { choice });
        if (this.multi) {
            this.myChoice = choice;
            this.render(false);
        }
    }

    /**
     * @param {unknown} _args
     * @param {boolean} _isCurrentPlayerActive
     */
    onLeavingState(_args, _isCurrentPlayerActive) {
        this.deckPress.unbind();
    }
}

/**
 * AI の探査手番（状態 70。GAME 状態。020 §6-1・§6-6）。アクティブなプレイヤーはいないので、操作は出さず、
 * ステータスバーに AI が探査中と出す（強調は exploreTurnStarted の手番の表示が AI の領域に付ける）。
 * GAME 状態は、サーバーが同じ処理の中で次へ進むので、クライアントが入ることは少ない（再読み込みの途中など）。
 * 通常は notif_exploreTurnStarted が同じ表示を出す。
 */
class ExploreAiTurn {
    /**
     * @param {Game} game
     * @param {Bga} bga
     */
    constructor(game, bga) {
        this.game = game;
        this.bga = bga;
    }

    /** @param {unknown} _args */
    onEnteringState(_args) {
        this.game.showAiExploring();
    }

    /**
     * @param {unknown} _args
     * @param {boolean} _isCurrentPlayerActive
     */
    onLeavingState(_args, _isCurrentPlayerActive) {}
}

/**
 * 探査手番（状態 43。009 §9.2）。
 * 探査できるカード・未確認帯域・探査山札の上を選択可能にし（判定はサーバーが args で送る）、選ぶ → [Explore] で確定、[Cancel] で選び直す。
 * 山札の上は選んだ時点では公開されない（確定で公開して獲得し、取り消せない）。[Pass] はいつでも押せる。
 * 探査できる対象がないときはサーバーが自動パスするので、この状態には入らない（ログに出る）。
 */
class ExploreChoose {
    /**
     * @param {Game} game
     * @param {Bga} bga
     */
    constructor(game, bga) {
        this.game = game;
        this.bga = bga;
        /** @type {{ source: 'row' | 'unknown' | 'deck', cardId: number, cost: number } | null} */
        this.selection = null;
        /** @type {{ element: HTMLElement, handler: () => void }[]} 山札に付けたクリック処理（状態を出るときに外す） */
        this.deckHandlers = [];
        /** 012 の追加探査（探査するかパスするかを選ぶ） */
        this.additional = false;
        /** そのラウンドの探査出力（タイトルに出す） */
        this.output = 0;
        /** 選べる対象が 1 つもないか */
        this.noTargets = false;
    }

    /**
     * @param {{ output?: number, rowTargets?: { cardId: number }[], unknownTarget?: { cardId: number } | null, deckTargets?: { cost: number }[], additional?: boolean }} args
     * @param {boolean} isCurrentPlayerActive
     */
    onEnteringState(args, isCurrentPlayerActive) {
        this.selection = null;
        this.additional = args.additional === true;
        this.output = int(args.output ?? 0);
        this.noTargets = (args.rowTargets ?? []).length === 0 && !args.unknownTarget && (args.deckTargets ?? []).length === 0;
        if (!isCurrentPlayerActive) {
            this.bga.statusBar.setTitle(this.additional ? _('${actplayer} may explore one more card') : _('${actplayer} must explore or pass'));
            return;
        }
        this.enableTargets(args);
        this.render();
    }

    /**
     * @param {unknown} _args
     * @param {boolean} _isCurrentPlayerActive
     */
    onLeavingState(_args, _isCurrentPlayerActive) {
        for (const stock of this.targetStocks()) {
            stock.setSelectionMode('none');
            stock.onSelectionChange = undefined;
        }
        for (const { element, handler } of this.deckHandlers) {
            element.removeEventListener('click', handler);
        }
        clearPileStates(this.game);
        this.deckHandlers = [];
        this.selection = null;
    }

    /** 探査対象になりうるカードの置き場（列と未確認帯域） */
    targetStocks() {
        return [...Object.values(this.game.rowStocks), this.game.unknownStock];
    }

    /**
     * @param {{ rowTargets?: { cardId: number }[], unknownTarget?: { cardId: number } | null, deckTargets?: { cost: number }[] }} args
     */
    enableTargets(args) {
        const rowIds = new Set((args.rowTargets ?? []).map((t) => int(t.cardId)));
        const unknownId = args.unknownTarget === null || args.unknownTarget === undefined ? null : int(args.unknownTarget.cardId);
        for (const cost of COSTS) {
            const stock = this.game.rowStocks[cost];
            stock.setSelectionMode('single', stock.getCards().filter((/** @type {MjCard} */ c) => rowIds.has(int(c.id))));
            stock.onSelectionChange = (/** @type {MjCard[]} */ selection) => this.onCardSelected('row', stock, selection);
        }
        const unknown = this.game.unknownStock;
        unknown.setSelectionMode('single', unknown.getCards().filter((/** @type {MjCard} */ c) => int(c.id) === unknownId));
        unknown.onSelectionChange = (/** @type {MjCard[]} */ selection) => this.onCardSelected('unknown', unknown, selection);

        const deckCosts = new Set((args.deckTargets ?? []).map((t) => int(t.cost)));
        for (const cost of COSTS) {
            const element = this.game.exploreDecks[cost].getElement();
            const selectable = deckCosts.has(cost);
            setPileState(this.game, cost, selectable ? 'selectable' : 'unselectable');
            if (selectable) {
                const handler = () => this.onDeckSelected(cost);
                element.addEventListener('click', handler);
                this.deckHandlers.push({ element, handler });
            }
        }
    }

    /**
     * @param {'row' | 'unknown'} source
     * @param {any} stock
     * @param {MjCard[]} selection
     */
    onCardSelected(source, stock, selection) {
        this.game.hideZoom();
        if (selection.length === 0) {
            this.selection = null;
        } else {
            this.clearSelection(stock);
            this.selection = { source, cardId: int(selection[0].id), cost: 0 };
        }
        this.render();
    }

    /**
     * 山札の上を選ぶ（この時点ではカードを公開しない）。もう一度押すと選択を外す。
     *
     * @param {number} cost
     */
    onDeckSelected(cost) {
        const already = this.selection?.source === 'deck' && this.selection.cost === cost;
        this.clearSelection(null);
        if (!already) {
            this.selection = { source: 'deck', cardId: 0, cost };
            setPileState(this.game, cost, 'selected');
        }
        this.render();
    }

    /**
     * 選択を外す。keep の置き場の選択は残す。
     *
     * @param {any} keep
     */
    clearSelection(keep) {
        for (const stock of this.targetStocks()) {
            if (stock !== keep) {
                stock.unselectAll(true);
            }
        }
        for (const cost of COSTS) {
            const el = this.game.exploreDecks[cost].getElement();
            if (el.classList.contains('mj-selected')) {
                setPileState(this.game, cost, 'selectable');
            }
        }
        this.selection = null;
    }

    /** タイトルとボタン: 選ぶ → [Explore]（確定）・[Cancel]、[Pass] はいつでも */
    render() {
        const selection = this.selection;
        this.bga.statusBar.removeActionButtons();
        if (selection === null) {
            const output = String(this.output);
            if (this.noTargets) {
                this.bga.statusBar.setTitle(_('No card is within your Output (${output}). You must pass').replace('${output}', output));
            } else {
                this.bga.statusBar.setTitle(
                    (this.additional
                        ? _('${you} may explore one more card, or pass (Output: ${output})')
                        : _('${you} must explore or pass (Output: ${output})')
                    ).replace('${output}', output),
                );
            }
        } else if (selection.source === 'deck') {
            this.bga.statusBar.setTitle(
                _('Explore the top card of the Cost ${cost} supply pile? It will be revealed and cannot be undone').replace('${cost}', String(selection.cost)),
            );
        } else {
            this.bga.statusBar.setTitle(_('Explore the selected card?'));
        }
        if (selection !== null) {
            this.bga.statusBar.addActionButton(
                _('Explore'),
                () => this.bga.actions.performAction('actExplore', { source: selection.source, cardId: selection.cardId, cost: selection.cost }),
                { color: 'primary' },
            );
            this.bga.statusBar.addActionButton(_('Cancel'), () => {
                this.clearSelection(null);
                this.render();
            }, { color: 'alert' });
            return;
        }
        if (!this.noTargets) {
            this.bga.statusBar.addActionButton(_('Explore'), () => {}, {
                color: 'primary',
                disabled: true,
                tooltip: _('Select a card or a supply pile first'),
            });
        }
        this.bga.statusBar.addActionButton(_('Pass'), () => this.bga.actions.performAction('actPass'), { color: 'alert' });
    }
}


/**
 * 043 暴走転送ポッド（状態 31）。対象の全員が、引いたカードを山札に戻すかを同時に・互いに見えない状態で決める（010 H8）。
 * 押した時点で確定する。決定の内容は全員が決めるまで他人に見えない。
 */
class ReturnPodDecision {
    /**
     * @param {Game} game
     * @param {Bga} bga
     */
    constructor(game, bga) {
        this.game = game;
        this.bga = bga;
        /** @type {{ id: number } | null} */
        this.myCard = null;
        /** @type {boolean | null} */
        this.myDecision = null;
        /** この状態にいる間だけ true（遅れて返ってきた返事で、次の状態の画面を触らないための印。I-84） */
        this.inState = false;
    }

    /**
     * @param {{ _private?: { myCard?: { id: number } | null, myDecision?: boolean | null } }} args
     * @param {boolean} isCurrentPlayerActive
     */
    onEnteringState(args, isCurrentPlayerActive) {
        this.inState = true;
        this.myCard = args._private?.myCard ?? null;
        this.myDecision = args._private?.myDecision ?? null;
        this.game.highlightCards(this.myCard === null ? [] : [int(this.myCard.id)]);
        this.render(isCurrentPlayerActive);
    }

    /**
     * @param {unknown} _args
     * @param {boolean} isCurrentPlayerActive
     */
    onPlayerActivationChange(_args, isCurrentPlayerActive) {
        this.render(isCurrentPlayerActive);
    }

    /**
     * @param {unknown} _args
     * @param {boolean} _isCurrentPlayerActive
     */
    onLeavingState(_args, _isCurrentPlayerActive) {
        this.inState = false;
        this.game.highlightCards([]);
    }

    /** @param {boolean} isCurrentPlayerActive */
    render(isCurrentPlayerActive) {
        this.bga.statusBar.removeActionButtons();
        if (this.myCard === null) {
            this.bga.statusBar.setTitle(_('Other players must decide whether to return their drawn card'));
            return;
        }
        if (this.myDecision !== null || !isCurrentPlayerActive) {
            this.bga.statusBar.setTitle(
                this.myDecision === true
                    ? _('You chose to return your drawn card. Waiting for the other players')
                    : _('You chose to keep your drawn card. Waiting for the other players'),
            );
            return;
        }
        this.bga.statusBar.setTitle(_('${you} must decide whether to return your drawn card'));
        this.addButton(_('Return my drawn card'), true, 'primary');
        this.addButton(_('Keep my drawn card'), false, 'secondary');
    }

    /**
     * @param {string} label
     * @param {boolean} doReturn
     * @param {'primary' | 'secondary'} color
     */
    addButton(label, doReturn, color) {
        this.bga.statusBar.addActionButton(
            label,
            async () => {
                try {
                    await this.bga.actions.performAction('actDecideReturn', { doReturn }, { checkAction: false });
                } catch {
                    return; // 失敗は BGA が表示する。ここでは何も足さない（unhandled にしない）
                }
                if (!this.inState) {
                    return; // 返事が来る前に状態が移った（遅れた操作はサーバーが無視する。006 §4.4）
                }
                this.myDecision = doReturn;
                this.render(false);
            },
            { color },
        );
    }
}

/**
 * ストップをドローに変えるかの同時・非公開の決定（状態 25 `PrepSwitchChoice`・26 `DrawSwitchChoice`。A136・A120。022 §8-2 の M19）。
 * ReturnPodDecision と同じ形で、押した時点で確定する。裏向きのカードの券面は届かない（見ずに決める）。
 * 変えられない人（裏向きのカードがない）は「変える」が押せず、「ストップのまま」だけを押す。
 */
class StopSwitchChoice {
    /**
     * @param {Game} game
     * @param {Bga} bga
     */
    constructor(game, bga) {
        this.game = game;
        this.bga = bga;
        /** @type {{ canSwitch?: boolean, source?: { id: number, cardNo: number } | null, myDecision?: boolean | null } | null} */
        this.mine = null;
        /** @type {boolean | null} */
        this.myDecision = null;
    }

    /**
     * @param {{ _private?: { canSwitch?: boolean, source?: { id: number, cardNo: number } | null, myDecision?: boolean | null } }} args
     * @param {boolean} isCurrentPlayerActive
     */
    onEnteringState(args, isCurrentPlayerActive) {
        this.mine = args._private ?? null;
        this.myDecision = this.mine?.myDecision ?? null;
        const source = this.mine?.source;
        this.game.highlightCards(source === null || source === undefined ? [] : [int(source.id)]);
        this.render(isCurrentPlayerActive);
    }

    /**
     * @param {unknown} _args
     * @param {boolean} isCurrentPlayerActive
     */
    onPlayerActivationChange(_args, isCurrentPlayerActive) {
        this.render(isCurrentPlayerActive);
    }

    /**
     * @param {unknown} _args
     * @param {boolean} _isCurrentPlayerActive
     */
    onLeavingState(_args, _isCurrentPlayerActive) {
        this.game.highlightCards([]);
        this.bga.statusBar.removeActionButtons();
    }

    /** @param {boolean} isCurrentPlayerActive */
    render(isCurrentPlayerActive) {
        this.bga.statusBar.removeActionButtons();
        if (this.mine === null) {
            this.bga.statusBar.setTitle(_('Other players must decide whether to switch from Stop to Draw'));
            return;
        }
        if (this.myDecision !== null || !isCurrentPlayerActive) {
            this.bga.statusBar.setTitle(
                this.myDecision === true
                    ? _('You chose to switch to Draw. Waiting for the other players')
                    : _('You chose to stay stopped. Waiting for the other players'),
            );
            return;
        }
        const source = this.mine.source;
        const canSwitch = this.mine.canSwitch !== false;
        this.bga.statusBar.setTitle(
            source === null || source === undefined
                ? _('${you} may switch from Stop to Draw')
                : fmt(_('${you} may switch from Stop to Draw (${card})'), { card: this.game.cardNameOf(int(source.cardNo)) }),
        );
        this.addButton(_('Switch to Draw'), true, 'primary', !canSwitch);
        this.addButton(_('Stay stopped'), false, 'secondary', false);
    }

    /**
     * @param {string} label
     * @param {boolean} doSwitch
     * @param {'primary' | 'secondary'} color
     * @param {boolean} disabled
     */
    addButton(label, doSwitch, color, disabled) {
        this.bga.statusBar.addActionButton(
            label,
            async () => {
                await this.bga.actions.performAction('actDecideSwitch', { doSwitch }, { checkAction: false });
                this.myDecision = doSwitch;
                this.render(false);
            },
            { color, disabled },
        );
    }
}

/**
 * 探査場の列のカードを 1 枚選んで確定する状態の共通部品（008 のコピー元 32、007 のロック 34）。
 */
class RowCardChoice {
    /**
     * @param {Game} game
     * @param {Bga} bga
     * @param {{ title: string, others: string, button: string, action: string, skip?: { label: string, action: string } }} texts
     *     skip を渡すと、選ばずに進む（任意の効果の）ボタンを足す
     */
    constructor(game, bga, texts) {
        this.game = game;
        this.bga = bga;
        this.texts = texts;
        /** @type {number | null} */
        this.selected = null;
    }

    /**
     * @param {{ candidates?: { id: number }[] }} args
     * @param {boolean} isCurrentPlayerActive
     */
    onEnteringState(args, isCurrentPlayerActive) {
        this.selected = null;
        if (!isCurrentPlayerActive) {
            this.bga.statusBar.setTitle(this.texts.others);
            return;
        }
        this.bga.statusBar.setTitle(this.texts.title);
        this.game.enableRowSelection((args.candidates ?? []).map((c) => int(c.id)), (id) => {
            this.selected = id;
            this.render();
        });
        this.render();
    }

    /**
     * @param {unknown} _args
     * @param {boolean} _isCurrentPlayerActive
     */
    onLeavingState(_args, _isCurrentPlayerActive) {
        this.game.disableRowSelection();
        this.selected = null;
    }

    render() {
        this.bga.statusBar.removeActionButtons();
        const cardId = this.selected;
        this.bga.statusBar.addActionButton(
            this.texts.button,
            () => {
                if (cardId !== null) {
                    this.bga.actions.performAction(this.texts.action, { cardId });
                }
            },
            { color: 'primary', disabled: cardId === null, tooltip: cardId === null ? _('Select a card first') : undefined },
        );
        const skip = this.texts.skip;
        if (skip !== undefined) {
            this.bga.statusBar.addActionButton(skip.label, () => this.bga.actions.performAction(skip.action, {}), { color: 'secondary' });
        }
    }
}

/**
 * 138 簡易ワームホール（状態 33）。表にした山札の上のカードを、列の同じ探査コストのカードと入れ替えるか選ぶ。
 * 入れ替えても山札はシャッフルされず、入れ替えなければ山札の上に戻る。
 */
class WormholeChoice {
    /**
     * @param {Game} game
     * @param {Bga} bga
     */
    constructor(game, bga) {
        this.game = game;
        this.bga = bga;
        /** @type {number | null} */
        this.selected = null;
    }

    /**
     * @param {{ revealedCard?: { id: number, cardNo: number, art: number } | null, candidates?: { id: number }[] }} args
     * @param {boolean} isCurrentPlayerActive
     */
    onEnteringState(args, isCurrentPlayerActive) {
        this.selected = null;
        if (args.revealedCard !== null && args.revealedCard !== undefined) {
            this.game.showChoicePanel(_('Revealed from the top of the deck'), [args.revealedCard], null);
        }
        if (!isCurrentPlayerActive) {
            this.bga.statusBar.setTitle(_('${actplayer} must choose whether to swap a card'));
            return;
        }
        this.bga.statusBar.setTitle(_('${you} must choose whether to swap a card'));
        this.game.enableRowSelection((args.candidates ?? []).map((c) => int(c.id)), (id) => {
            this.selected = id;
            this.render();
        });
        this.render();
    }

    /**
     * @param {unknown} _args
     * @param {boolean} _isCurrentPlayerActive
     */
    onLeavingState(_args, _isCurrentPlayerActive) {
        this.game.disableRowSelection();
        this.game.hideChoicePanel();
        this.selected = null;
    }

    render() {
        this.bga.statusBar.removeActionButtons();
        const rowCardId = this.selected;
        this.bga.statusBar.addActionButton(
            _('Swap with the selected card'),
            () => {
                if (rowCardId !== null) {
                    this.bga.actions.performAction('actWormhole', { rowCardId });
                }
            },
            { color: 'primary', disabled: rowCardId === null, tooltip: rowCardId === null ? _('Select a card first') : undefined },
        );
        this.bga.statusBar.addActionButton(
            _('Do not swap'),
            () => this.bga.actions.performAction('actWormhole', { rowCardId: 0 }),
            { color: 'secondary' },
        );
    }
}

/**
 * 探査中の手番の初めの行動（状態 42。113 広範囲レーダー、115 局所的な地図）。優先度の大きい順に 1 つずつ出るので、使うか使わないかを選ぶ。
 * どちらも任意で、使えるものがなくなるか [Done] を押すと探査へ進む。
 */
class ExploreOnExploreChoice {
    /**
     * @param {Game} game
     * @param {Bga} bga
     */
    constructor(game, bga) {
        this.game = game;
        this.bga = bga;
        /** @type {{ cardId: number, kind: string, deckCosts: number[] }[]} */
        this.usable = [];
        /** @type {{ cardId: number, cost: number } | null} 011 で選んだ探査山札。未選択なら null */
        this.pile = null;
        /** @type {{ element: HTMLElement, handler: () => void }[]} */
        this.deckHandlers = [];
        /** @type {{ element: HTMLElement, handler: () => void }[]} 局所的な地図のカードに付けたクリック処理（状態を出るときに外す） */
        this.cardHandlers = [];
    }

    /**
     * 文の `${radar}`・`${map}` に、カードの名前（訳済み）を入れる。
     *
     * @param {string} text
     * @returns {string}
     */
    names(text) {
        return text
            .replaceAll('${radar}', this.game.cardNameOf(CARD_TYPE_ID.wideAreaRadar))
            .replaceAll('${map}', this.game.cardNameOf(CARD_TYPE_ID.localMap));
    }

    /**
     * @param {{ usable?: { cardId: number, kind: string, deckCosts: number[] }[] }} args
     * @param {boolean} isCurrentPlayerActive
     */
    onEnteringState(args, isCurrentPlayerActive) {
        this.usable = args.usable ?? [];
        this.pile = null;
        // 使える効果の名前と、その場でやることをタイトルに書く（作者指示 2026-10-19）
        const hasRadar = this.usable.some((u) => u.kind === 'radar');
        const hasMap = this.usable.some((u) => u.kind !== 'radar');
        if (!isCurrentPlayerActive) {
            if (hasRadar && hasMap) {
                this.bga.statusBar.setTitle(this.names(_('${actplayer} may use ${radar} and ${map}')));
            } else if (hasRadar) {
                this.bga.statusBar.setTitle(this.names(_('${actplayer} may use ${radar} (add the top card of a supply pile to the row)')));
            } else if (hasMap) {
                this.bga.statusBar.setTitle(this.names(_('${actplayer} may use ${map} (banish it to lower all Costs by 2 this turn)')));
            } else {
                this.bga.statusBar.setTitle(_('${actplayer} may use Exploring effects'));
            }
            return;
        }
        if (hasRadar && hasMap) {
            this.bga.statusBar.setTitle(this.names(_('${you} may use ${radar} (choose a supply pile to add its top card to the row) and ${map} (banish it to lower all Costs by 2 this turn)')));
        } else if (hasRadar) {
            this.bga.statusBar.setTitle(this.names(_('${you} may use ${radar}: choose a supply pile to add its top card to the row')));
        } else if (hasMap) {
            this.bga.statusBar.setTitle(this.names(_('${you} may use ${map}: banish it to lower all Costs by 2 this turn')));
        } else {
            this.bga.statusBar.setTitle(_('${you} may use Exploring effects'));
        }
        this.game.highlightCards(this.usable.map((u) => int(u.cardId)));
        // 013: 局所的な地図のカードを押しても、ボタンと同じ効果を使う
        for (const effect of this.usable) {
            if (effect.kind === 'radar') {
                continue;
            }
            const cardId = int(effect.cardId);
            const found = this.game.locate(cardId);
            const element = found === null ? null : found.stock.getCardElement(found.card);
            if (element === null || element === undefined) {
                continue;
            }
            const handler = () => {
                if (this.pile === null) {
                    this.bga.actions.performAction('actUseOnExplore', { cardId, deckCost: 0 });
                }
            };
            element.classList.add('mj-selectable');
            element.addEventListener('click', handler);
            this.cardHandlers.push({ element, handler });
        }
        // 011: 探査山札そのものを押して選ぶ（011 が複数あっても山札の選択は 1 つ。最初の 011 を使う）
        const radar = this.usable.find((u) => u.kind === 'radar');
        if (radar !== undefined) {
            const radarId = int(radar.cardId);
            const costs = new Set(radar.deckCosts.map(int));
            for (const cost of COSTS) {
                setPileState(this.game, cost, costs.has(cost) ? 'selectable' : 'unselectable');
                if (costs.has(cost)) {
                    const element = this.game.exploreDecks[cost].getElement();
                    const handler = () => this.onPileSelected(radarId, cost);
                    element.addEventListener('click', handler);
                    this.deckHandlers.push({ element, handler });
                }
            }
        }
        this.render();
    }

    /**
     * 山札を選ぶ（この時点ではカードを公開しない）。もう一度押すと選択を外す。
     *
     * @param {number} cardId
     * @param {number} cost
     */
    onPileSelected(cardId, cost) {
        const already = this.pile?.cost === cost;
        const radar = this.usable.find((u) => u.kind === 'radar');
        const costs = new Set((radar?.deckCosts ?? []).map(int));
        for (const c of COSTS) {
            setPileState(this.game, c, costs.has(c) ? 'selectable' : 'unselectable');
        }
        this.pile = null;
        if (!already) {
            this.pile = { cardId, cost };
            setPileState(this.game, cost, 'selected');
        }
        this.render();
    }

    render() {
        this.bga.statusBar.removeActionButtons();
        const pile = this.pile;
        if (pile !== null) {
            const { cardId, cost } = pile;
            this.bga.statusBar.addActionButton(
                this.names(_('${radar}: add the top card of the Cost ${cost} supply pile to the row')).replace('${cost}', String(cost)),
                () => this.bga.actions.performAction('actUseOnExplore', { cardId, deckCost: cost }),
                { color: 'primary' },
            );
            this.bga.statusBar.addActionButton(_('Cancel'), () => this.onPileSelected(cardId, cost), { color: 'alert' });
            return;
        }
        for (const effect of this.usable) {
            if (effect.kind !== 'radar') {
                const cardId = int(effect.cardId);
                this.bga.statusBar.addActionButton(
                    this.names(_('${map}: banish it to lower all Costs by 2 this turn')),
                    () => this.bga.actions.performAction('actUseOnExplore', { cardId, deckCost: 0 }),
                    { color: 'primary' },
                );
            }
        }
        this.bga.statusBar.addActionButton(_('Do not use'), () => this.bga.actions.performAction('actSkipOnExplore'), { color: 'secondary' });
    }

    /**
     * @param {unknown} _args
     * @param {boolean} _isCurrentPlayerActive
     */
    onLeavingState(_args, _isCurrentPlayerActive) {
        for (const { element, handler } of this.deckHandlers) {
            element.removeEventListener('click', handler);
        }
        this.deckHandlers = [];
        for (const { element, handler } of this.cardHandlers) {
            element.removeEventListener('click', handler);
            element.classList.remove('mj-selectable');
        }
        this.cardHandlers = [];
        clearPileStates(this.game);
        this.pile = null;
        this.usable = [];
        this.game.highlightCards([]);
    }
}

/**
 * 準備場の表向きのカードを選んで除外する状態の共通部品（45 の 004 は必須、51 の 058 は最大 1 枚）。
 */
class PrepExcludeChoice {
    /**
     * @param {Game} game
     * @param {Bga} bga
     * @param {{ title: string, others: string, button: string, skip: string | null }} texts skip が null なら必ず 1 枚選ぶ
     */
    constructor(game, bga, texts) {
        this.game = game;
        this.bga = bga;
        this.texts = texts;
        /** @type {number | null} */
        this.selected = null;
        /** @type {number | null} */
        this.playerId = null;
    }

    /**
     * @param {{ candidates?: { id: number }[] }} args
     * @param {boolean} isCurrentPlayerActive
     */
    onEnteringState(args, isCurrentPlayerActive) {
        this.selected = null;
        if (!isCurrentPlayerActive) {
            this.bga.statusBar.setTitle(this.texts.others);
            return;
        }
        this.bga.statusBar.setTitle(this.texts.title);
        this.playerId = int(this.bga.players.getCurrentPlayerId());
        this.game.enablePrepSelection(this.playerId, (args.candidates ?? []).map((c) => int(c.id)), (id) => {
            this.selected = id;
            this.render();
        });
        this.render();
    }

    /**
     * @param {unknown} _args
     * @param {boolean} _isCurrentPlayerActive
     */
    onLeavingState(_args, _isCurrentPlayerActive) {
        if (this.playerId !== null) {
            this.game.disablePrepSelection(this.playerId);
        }
        this.playerId = null;
        this.selected = null;
    }

    render() {
        this.bga.statusBar.removeActionButtons();
        const cardId = this.selected;
        this.bga.statusBar.addActionButton(
            this.texts.button,
            () => {
                if (cardId !== null) {
                    this.bga.actions.performAction('actExcludePrepCard', { cardId });
                }
            },
            { color: 'primary', disabled: cardId === null, tooltip: cardId === null ? _('Select a card first') : undefined },
        );
        if (this.texts.skip !== null) {
            this.bga.statusBar.addActionButton(this.texts.skip, () => this.bga.actions.performAction('actExcludePrepCard', { cardId: 0 }), { color: 'secondary' });
        }
    }
}

/**
 * 034 粉塵バキューマ（状態 46）。探査場の [Solar System] または [Milky Way] のみを持つカードを 1 枚、無料で獲得する（必須）。
 * 列のカードか、コスト 2・4 の探査山札の上を選ぶ。山札の上は獲得するまで公開されない。
 */
class FreeAcquireChoice {
    /**
     * @param {Game} game
     * @param {Bga} bga
     */
    constructor(game, bga) {
        this.game = game;
        this.bga = bga;
        /** @type {{ type: 'row' | 'deck' | 'unknown', ref: number } | null} */
        this.selection = null;
        /** @type {{ element: HTMLElement, handler: () => void }[]} */
        this.deckHandlers = [];
        /** Unknown が候補のときの、そのカードの ID（なければ null） */
        this.unknownId = null;
    }

    /**
     * @param {{ rowCandidates?: { id: number }[], deckCandidates?: number[], unknownCandidate?: { id: number } | null }} args
     * @param {boolean} isCurrentPlayerActive
     */
    onEnteringState(args, isCurrentPlayerActive) {
        this.selection = null;
        if (!isCurrentPlayerActive) {
            this.bga.statusBar.setTitle(_('${actplayer} must choose a card to gain for free'));
            return;
        }
        this.bga.statusBar.setTitle(_('${you} must choose a card to gain for free'));
        this.unknownId = args.unknownCandidate === null || args.unknownCandidate === undefined ? null : int(args.unknownCandidate.id);
        const selectable = (args.rowCandidates ?? []).map((c) => int(c.id));
        if (this.unknownId !== null) {
            selectable.push(this.unknownId); // 効果による獲得でも Unknown を選べる（Q559）
        }
        this.game.enableRowSelection(selectable, (id) => {
            this.clearDeck();
            this.selection = id === null ? null : { type: id === this.unknownId ? 'unknown' : 'row', ref: id };
            this.render();
        });
        const costs = new Set((args.deckCandidates ?? []).map(int));
        for (const cost of COSTS) {
            const element = this.game.exploreDecks[cost].getElement();
            setPileState(this.game, cost, costs.has(cost) ? 'selectable' : 'unselectable');
            if (costs.has(cost)) {
                const handler = () => this.onDeckSelected(cost);
                element.addEventListener('click', handler);
                this.deckHandlers.push({ element, handler });
            }
        }
        this.render();
    }

    /**
     * @param {unknown} _args
     * @param {boolean} _isCurrentPlayerActive
     */
    onLeavingState(_args, _isCurrentPlayerActive) {
        this.game.disableRowSelection();
        for (const { element, handler } of this.deckHandlers) {
            element.removeEventListener('click', handler);
        }
        clearPileStates(this.game);
        this.deckHandlers = [];
        this.selection = null;
    }

    clearDeck() {
        for (const cost of COSTS) {
            if (this.game.exploreDecks[cost].getElement().classList.contains('mj-selected')) {
                setPileState(this.game, cost, 'selectable');
            }
        }
    }

    /** @param {number} cost */
    onDeckSelected(cost) {
        const already = this.selection?.type === 'deck' && this.selection.ref === cost;
        this.clearDeck();
        for (const stock of [...Object.values(this.game.rowStocks), this.game.unknownStock]) {
            stock.unselectAll(true);
        }
        this.selection = null;
        if (!already) {
            this.selection = { type: 'deck', ref: cost };
            setPileState(this.game, cost, 'selected');
        }
        this.render();
    }

    render() {
        this.bga.statusBar.removeActionButtons();
        const selection = this.selection;
        this.bga.statusBar.addActionButton(
            _('Gain the selected card for free'),
            () => {
                if (selection !== null) {
                    this.bga.actions.performAction('actFreeAcquire', { type: selection.type, ref: selection.ref });
                }
            },
            { color: 'primary', disabled: selection === null, tooltip: selection === null ? _('Select a card first') : undefined },
        );
    }
}

/**
 * 055 ブラックホール発生機（状態 47）。自分のデッキ（山札・準備場・獲得・裏向き）から最大 2 枚を除外する。
 * 「デッキ」を参照する効果なので、解決中だけ本人にデッキ全体の券面が届く（_private.deckCards）。
 */
class DeckExcludeChoice {
    /**
     * @param {Game} game
     * @param {Bga} bga
     */
    constructor(game, bga) {
        this.game = game;
        this.bga = bga;
        /** @type {number[]} */
        this.selected = [];
    }

    /**
     * @param {{ max?: number, _private?: { deckCards?: { id: number, cardNo: number, art: number, zone: string, sideways?: boolean }[] } }} args
     * @param {boolean} isCurrentPlayerActive
     */
    onEnteringState(args, isCurrentPlayerActive) {
        this.selected = [];
        if (!isCurrentPlayerActive) {
            this.bga.statusBar.setTitle(_('${actplayer} may banish up to 2 of their cards'));
            return;
        }
        this.bga.statusBar.setTitle(_('${you} may banish up to 2 of your cards'));
        const cards = args._private?.deckCards ?? [];
        const candidates = cards.map((c) => ({ id: int(c.id), cardNo: int(c.cardNo), art: int(c.art), zone: c.zone, caption: c.zone === 'dock' && c.sideways === true ? _('Sideways') : '' }));
        this.game.showPickPanel(_('All your cards (choose up to 2 to banish)'), candidates, int(args.max ?? 2), (ids) => {
            this.selected = ids;
            this.render();
        });
        this.render();
    }

    /**
     * @param {unknown} _args
     * @param {boolean} _isCurrentPlayerActive
     */
    onLeavingState(_args, _isCurrentPlayerActive) {
        this.game.hideChoicePanel();
        this.selected = [];
    }

    render() {
        this.bga.statusBar.removeActionButtons();
        const cardIds = this.selected;
        this.bga.statusBar.addActionButton(
            _('Banish the selected cards'),
            () => {
                if (cardIds.length > 0) {
                    this.bga.actions.performAction('actExcludeDeckCards', { cardIds });
                }
            },
            { color: 'primary', disabled: cardIds.length === 0, tooltip: cardIds.length === 0 ? _('Select up to 2 cards first') : undefined },
        );
        this.bga.statusBar.addActionButton(_('Do not banish'), () => this.bga.actions.performAction('actExcludeDeckCards', { cardIds: [] }), { color: 'secondary' });
    }
}

/**
 * 自分にしか影響しない選択付きのドロー時効果（状態 35。005・009・010・014・020・035・050・052）。
 * 効果の種類は本人用の _private.effect で区別する。見た山札のカードは本人にだけ届く。
 */
class SimultaneousEffects {
    /**
     * @param {Game} game
     * @param {Bga} bga
     */
    constructor(game, bga) {
        this.game = game;
        this.bga = bga;
        /** @type {number | null} */
        this.selected = null;
        /** @type {SimulPrivate | null} */
        this.mine = null;
        this.built = false;
    }

    /**
     * @typedef {object} SimulPrivate
     * @property {string} effect
     * @property {{ id: number, cardNo: number, art: number }[]} seenCards
     * @property {{ id: number, cardNo: number, art: number }[]} candidates
     * @property {{ id: number } | null} prevCard
     * @property {string} effectName
     */

    /**
     * @param {{ _private?: SimulPrivate }} args
     * @param {boolean} isCurrentPlayerActive
     */
    onEnteringState(args, isCurrentPlayerActive) {
        this.mine = args._private ?? null;
        this.built = false;
        this.onPlayerActivationChange(args, isCurrentPlayerActive);
    }

    /**
     * 状態に入った直後は、サーバーがまだ本人をアクティブにしていないことがある（setPlayersMultiactive は入場後）。
     * そのため選択の UI は、本人がアクティブになった時点で作る。
     *
     * @param {unknown} _args
     * @param {boolean} isCurrentPlayerActive
     */
    onPlayerActivationChange(_args, isCurrentPlayerActive) {
        const mine = this.mine;
        if (mine === null || mine.effect === undefined || !isCurrentPlayerActive) {
            this.built = false;
            this.selected = null;
            this.bga.statusBar.removeActionButtons();
            this.game.hideChoicePanel();
            this.game.highlightCards([]);
            this.bga.statusBar.setTitle(_('Some players must resolve their effects'));
            return;
        }
        if (this.built) {
            return;
        }
        this.built = true;
        this.selected = null;
        this.bga.statusBar.removeActionButtons();
        this.setEffectTitle(mine);
        switch (mine.effect) {
            case 'arrangeTop':
                this.arrangeTop(mine);
                break;
            case 'topOrBottom':
                this.topOrBottom(mine);
                break;
            case 'pickOne':
                this.pickOne(mine);
                break;
            case 'pickFromDeck':
                this.pickFromDeck(mine);
                break;
            default:
                this.yesNo(mine);
        }
    }

    /**
     * @param {unknown} _args
     * @param {boolean} _isCurrentPlayerActive
     */
    onLeavingState(_args, _isCurrentPlayerActive) {
        this.game.hideChoicePanel();
        this.game.highlightCards([]);
        this.selected = null;
        this.mine = null;
        this.built = false;
    }

    /**
     * 何をすればよいかを、効果名つきでタイトルに出す。
     *
     * @param {SimulPrivate} mine
     */
    setEffectTitle(mine) {
        /** @type {Record<string, string>} */
        const titles = {
            arrangeTop: _('${you} must resolve ${effect}: choose the card to put on top'),
            topOrBottom: _('${you} must resolve ${effect}: put the card back on top or on the bottom'),
            pickOne: _('${you} must resolve ${effect}: choose the card to put on top'),
            pickFromDeck: _('${you} may resolve ${effect}: choose a card to put on top'),
        };
        const title = titles[mine.effect] ?? _('${you} must resolve ${effect}: return and redraw, or not');
        const effect = mine.effectName !== undefined && mine.effectName !== '' ? mine.effectName : _('your effect');
        this.bga.statusBar.setTitle(title.replace('${effect}', effect));
    }

    /**
     * 操作を送る。失敗は BGA が表示するので、ここでは受け止めるだけ（unhandled にしない）。
     * 状態が移った直後に届いた操作はサーバーが無視する（Game.php の受け皿。006 §4.4）。
     *
     * @param {string} action
     * @param {Record<string, unknown>} params
     * @returns {Promise<void>}
     */
    async perform(action, params) {
        try {
            await this.bga.actions.performAction(action, params);
        } catch {
            // BGA が表示する
        }
    }

    /**
     * @param {string} label
     * @param {() => Promise<unknown> | void} handler
     * @param {'primary' | 'secondary'} [color]
     */
    button(label, handler, color = 'primary') {
        this.bga.statusBar.addActionButton(label, handler, { color });
    }

    /**
     * 選んだカードで確定するボタン。未選択の間は灰で出す。
     *
     * @param {string} label
     * @param {number | null} id 選んだカード（未選択なら null）
     * @param {(id: number) => Promise<unknown> | void} handler
     */
    confirmButton(label, id, handler) {
        this.bga.statusBar.addActionButton(
            label,
            () => {
                if (id !== null) {
                    handler(id);
                }
            },
            { color: 'primary', disabled: id === null, tooltip: id === null ? _('Select a card first') : undefined },
        );
    }

    /**
     * 005: 見た 2 枚の並び。一番上にするカードを選ぶ（残りが 2 番目）。
     *
     * @param {SimulPrivate} mine
     */
    arrangeTop(mine) {
        const [first, second] = mine.seenCards;
        this.game.showChoicePanel(_('Choose the card to put on top (the other goes second)'), mine.seenCards, (id) => {
            this.bga.statusBar.removeActionButtons();
            this.selected = id;
            const other = int(first.id) === id ? second : first;
            this.confirmButton(_('Put the selected card on top'), id, (cardId) => this.perform('actArrangeTop', { firstId: cardId, secondId: int(other.id) }));
            this.button(_('Keep this order'), () => this.perform('actArrangeTop', { firstId: int(first.id), secondId: int(second.id) }), 'secondary');
        });
        this.confirmButton(_('Put the selected card on top'), null, () => {});
        this.button(_('Keep this order'), () => this.perform('actArrangeTop', { firstId: int(first.id), secondId: int(second.id) }), 'secondary');
    }

    /**
     * 010: 見たカードを山札の上に戻すか、下に置くか。
     *
     * @param {SimulPrivate} mine
     */
    topOrBottom(mine) {
        this.game.showChoicePanel(_('The top card of your deck'), mine.seenCards, null);
        this.button(_('Put it back on top'), () => this.perform('actTopOrBottom', { position: 'top' }));
        this.button(_('Put it on the bottom'), () => this.perform('actTopOrBottom', { position: 'bottom' }), 'secondary');
    }

    /**
     * 052: 見た 2 枚から山札の上に戻す 1 枚（残りは山札の下）。
     *
     * @param {SimulPrivate} mine
     */
    pickOne(mine) {
        this.game.showChoicePanel(_('Choose the card to put on top (the other goes to the bottom)'), mine.seenCards, (id) => {
            this.bga.statusBar.removeActionButtons();
            this.selected = id;
            this.confirmButton(_('Put the selected card on top'), id, (cardId) => this.perform('actPickOne', { cardId }));
        });
        this.confirmButton(_('Put the selected card on top'), null, () => {});
    }

    /**
     * 020・035・050: 山札から 1 枚を選んで一番上に置く（任意）。選ばなくてもシャッフルする。
     *
     * @param {SimulPrivate} mine
     */
    pickFromDeck(mine) {
        this.game.showChoicePanel(_('Cards in your deck you may put on top'), mine.candidates, (id) => {
            this.bga.statusBar.removeActionButtons();
            this.selected = id;
            this.confirmButton(_('Put the selected card on top'), id, (cardId) => this.perform('actPickFromDeck', { cardId }));
            this.button(_('Do not pick (shuffle only)'), () => this.perform('actPickFromDeck', { cardId: 0 }), 'secondary');
        });
        this.confirmButton(_('Put the selected card on top'), null, () => {});
        this.button(_('Do not pick (shuffle only)'), () => this.perform('actPickFromDeck', { cardId: 0 }), 'secondary');
    }

    /**
     * 009・014: 準備場のカードを山札に戻してシャッフルし、引き直すか。対象は準備場で強調する。
     *
     * @param {SimulPrivate} mine
     */
    yesNo(mine) {
        const targets = mine.prevCard !== null ? [mine.prevCard] : mine.candidates;
        this.game.highlightCards(targets.map((c) => int(c.id)));
        this.button(_('Return and redraw'), () => this.perform('actYesNo', { yes: true }));
        this.button(_('Do not return'), () => this.perform('actYesNo', { yes: false }), 'secondary');
    }
}

/**
 * 効果の選択の要求（状態 27 の `args._private`。サーバーの EffectRequests::view の形。021 §6-6c）。
 *
 * @typedef {object} EffectRequest
 * @property {string} type 要求の種類（pick・confirm・assign・order）
 * @property {{ id: number, cardNo: number }} source 発動元のカード
 * @property {{ id: number | string, cardNo: number, art: number, zone: string, sideways?: boolean, cost?: number, noDests?: string[] }[]} candidates
 *   候補。zone は rig の `prep`・整備場の `dock`・探査列の `row`・探査山札の上の `pile`（id は -コスト）・`deck`・`acquired`・`facedown`・`void`
 * @property {number} min
 * @property {number} max
 * @property {string[]} dests
 * @property {(number | string)[] | null} items
 * @property {boolean} optional
 * @property {string} prompt 文言のキー（Flow/DisposeEffects.php の PROMPT_*。知らないキーは、種類ごとの既定の文にする）
 */

/** 盤面の領域の中で直接選べる候補の zone（これ以外の zone が混じるときは、選択パネルで選ぶ。022 §8-1） */
const EFFECT_DIRECT_ZONES = new Set(['prep', 'dock', 'row', 'pile', 'unknown']);

/**
 * 効果の選択（pick・confirm）の、ステータスバーの文とボタンの文。キーはサーバーの `prompt`（022 §8-3b）。
 * 文は `${you}`（BGA が置き換える）・`${card}`（発動元のカード名）・`${count}`（pick の最大枚数）を使う。
 * 知らないキーは種類ごとの既定の文（`default`）にする。`_()` は実行時に呼ぶ（翻訳が読み込まれた後）。
 *
 * @param {EffectRequest} request
 * @returns {{ title: string, button: string, skip: string }}
 */
function effectPromptTexts(request) {
    const optional = request.optional === true || int(request.min) === 0;
    const all = request.candidates.length > 0 && int(request.max) >= request.candidates.length;
    switch (request.prompt) {
        // ---- pick ----
        case 'pileDock':
            return { title: optional ? _('${you} may dock up to ${count} card(s) from your deck') : _('${you} must dock ${count} card(s) from your deck'), button: _('Dock the selected cards'), skip: _('Do not dock') };
        case 'deckDock':
            return { title: _('${you} may dock up to ${count} of your cards'), button: _('Dock the selected cards'), skip: _('Do not dock') };
        case 'deckBanish':
            return { title: all ? _('${you} may banish any number of your cards') : _('${you} may banish up to ${count} of your cards'), button: _('Banish the selected cards'), skip: _('Do not banish') };
        case 'deckDockOrBanish':
            return { title: _('${you} may choose up to ${count} of your cards to dock or banish'), button: _('Choose the selected cards'), skip: _('Do not choose') };
        case 'voidDock':
            return { title: _('${you} must dock ${count} card(s) from the void'), button: _('Dock the selected cards'), skip: _('Do not dock') };
        case 'searchToTop':
            return { title: _('${you} must choose ${count} card(s) in your deck to put on top'), button: _('Put the selected cards on top of your deck'), skip: _('Do not choose') };
        case 'dockToDeckTop':
            return { title: _('${you} may put 1 card from your dock on top of your deck'), button: _('Put the selected card on top of your deck'), skip: _('Do not put') };
        case 'dockTurn':
            return { title: _('${you} may turn upright cards in your dock sideways'), button: _('Turn the selected cards in your dock sideways'), skip: _('Do not turn') };
        case 'swapDockCard':
            return { title: _('${you} may swap 1 card in your dock with a card of the same Cost in the row'), button: _('Swap the selected card'), skip: _('Do not swap') };
        case 'swapRowCard':
            return { title: _('${you} must choose a card of the same Cost in the row'), button: _('Swap with the selected card'), skip: _('Do not swap') };
        case 'swapBoltDock':
            return { title: _('${you} may dock ${card} and move 1 card from your dock to your rig'), button: _('Move the selected card to your rig'), skip: _('Do not swap') };
        case 'gainToTop':
            return { title: _('${you} must choose a card to gain on top of your deck'), button: _('Gain the selected card on top of your deck'), skip: _('Do not gain') };
        case 'additionalGain':
            return { title: _('${you} must choose another card to gain (${card})'), button: _('Gain the selected card'), skip: _('Do not gain') };
        // ---- confirm ----
        case 'dockPrevious':
            return { title: _('${you} may dock the previous card in your rig'), button: _('Dock it'), skip: _('Do not dock') };
        case 'dockGained':
            return { title: _('${you} may dock the card you gained'), button: _('Dock it'), skip: _('Do not dock') };
        case 'searchConfirm':
            return { title: _('${you} may search your deck for cards to put on top'), button: _('Search'), skip: _('Do not search') };
        case 'drawTwice':
            return { title: _('${you} may trigger the On Draw effects of the card you drew twice'), button: _('Trigger twice'), skip: _('Do not trigger twice') };
        case 'swapBoltDrawn':
            return { title: _('${you} may dock the card you drew and move ${card} to your rig'), button: _('Swap'), skip: _('Do not swap') };
        case 'anomalyBottomRefill':
            return { title: _('${you} may put the card you drew and ${card} on the bottom of your deck, then refill 1 card'), button: _('Put them on the bottom'), skip: _('Do not put') };
        case 'rigDock':
            return { title: optional ? _('${you} may dock up to ${count} card(s) from your rig') : _('${you} must dock ${count} card(s) from your rig'), button: _('Dock the selected cards'), skip: _('Do not dock') };
        case 'dockKeep':
            return { title: _('${you} may choose up to ${count} card(s) in your dock to keep as they are'), button: _('Keep the selected cards'), skip: _('Do not keep') };
        case 'returnNext':
            return { title: _('${you} must choose which Return effect to resolve next'), button: _('Resolve this effect'), skip: _('Do not resolve') };
        // ---- order（1 回に 1 つ選ぶ。${position}・${total} は何番目か） ----
        case 'gainOrder':
        case 'drawOrder':
            return { title: _('${you} must choose which effect to resolve next'), button: _('Resolve this effect'), skip: '' };
        case 'orderOnTop':
            return { title: _('${you} must choose card ${position} of ${total} from the top of your deck'), button: _('Put it there'), skip: '' };
        case 'orderOnBottom':
            return { title: _('${you} must choose card ${position} of ${total} to put on the bottom of your deck (the last one goes lowest)'), button: _('Put it there'), skip: '' };
        case 'returnTopOrder':
            return { title: _('${you} must choose card ${position} of ${total} to put on top of your deck (the last one ends up on top)'), button: _('Put it there'), skip: '' };
        // ---- assign（1 枚ずつ。${card} は聞いている 1 枚。${position}・${total} は何枚目か） ----
        case 'peekDockOrReturn':
            return { title: _('${you} may dock ${card} or put it back on top of your deck'), button: '', skip: '' };
        case 'peekBanishOrReturn':
            return { title: _('${you} may banish ${card} or put it back on top of your deck'), button: '', skip: '' };
        case 'peekBanishThenGain':
            return { title: _('${you} may banish ${card} to gain a card, or put it back on top of your deck'), button: '', skip: '' };
        case 'peekEach':
            return { title: _('${you} must choose where to put ${card} (${position} of ${total})'), button: '', skip: '' };
        case 'assignDockOrBanish':
            return { title: _('${you} must choose whether to dock or banish ${card} (${position} of ${total})'), button: '', skip: '' };
        // ---- confirm（続き） ----
        case 'returnDock':
            return { title: _('${you} may dock ${card} at the Return phase'), button: _('Dock it'), skip: _('Do not dock') };
        case 'flipAmulet':
            return { title: _('${you} may flip the Amulet'), button: _('Flip it'), skip: _('Do not flip') };
        default:
            break;
    }
    // 知らないキー: 種類ごとの既定の文
    if (request.type === 'confirm') {
        return { title: _('${you} may resolve ${card}'), button: _('Use the effect'), skip: _('Do not use') };
    }
    if (request.type === 'assign') {
        return { title: _('${you} must choose where to put ${card}'), button: '', skip: '' };
    }
    if (request.type === 'order') {
        return { title: _('${you} must choose card ${position} of ${total} to resolve next'), button: _('Choose the selected card'), skip: '' };
    }
    return {
        title: optional ? _('${you} may resolve ${card}: choose cards') : _('${you} must resolve ${card}: choose cards'),
        button: _('Choose the selected cards'),
        skip: _('Do not choose'),
    };
}

/**
 * 汎用の効果の選択（状態 27。多重アクティブ。ABYSS の効果。022 §8・I-67）。
 * 自分に要求があるとき（`args._private`）は、種類ごとの画面を出す。pick はカードのある場所で部品を分け（盤面に見えるカード =
 * 準備場・整備場・探査列・探査山札の上は領域の中で直接、見えないカード = 山札・デッキ全体・除外場は選択パネルで）、confirm は「する・しない」の 2 つのボタン。
 * 要求のない人・他の人には、誰を待っているか（公開の `pending`）を文と発動元のカードの強調で示す。
 * 1 つ答えると同じ人に次の要求が出ることがあるので、要求の中身（署名）が変わったら画面を作り直す
 * （サーバーが通知 `effectRequest`・`effectPending` で届ける。I-68）。
 * assign は 1 枚ずつ行き先を聞き（最後に 1 回だけ送る）、order は 1 回に 1 つずつ選ばせる（最後の 1 つは自動。最後に 1 回だけ送る）。
 * 知らない種類の要求は、文だけを出して操作は出さない。
 */
class EffectChoice {
    /**
     * @param {Game} game
     * @param {Bga} bga
     */
    constructor(game, bga) {
        this.game = game;
        this.bga = bga;
        /** @type {{ pending?: { playerId: number, sourceCardId: number, sourceCardNo: number }[], _private?: EffectRequest } | null} */
        this.args = null;
        /** いま画面に出している要求の署名（JSON）。空なら何も出していない */
        this.signature = '';
        /** 答えを送り終えた要求の署名。同じ要求の args が来ても、作り直さない */
        this.answered = '';
        /** @type {EffectRequest | null} */
        this.request = null;
        /** @type {number[]} 選んだカード（pick。探査山札の上は -コスト） */
        this.selected = [];
        /** @type {Record<string, number[]>} 領域ごとの選び（prep・dock・row・pile） */
        this.groups = {};
        /** @type {(() => void)[]} 画面を片付ける処理 */
        this.cleanups = [];
        /** @type {Record<string, () => void>} 領域ごとの「選びを外す」処理（max が 1 のとき、別の領域を選んだら外す） */
        this.clearers = {};
        /** @type {number[]} order: ここまでに選んだ順（先頭が最初） */
        this.orderChosen = [];
        /** order を 1 つずつ選ばせているか（確定のボタンが、答えを送らず次の 1 つへ進む） */
        this.orderMode = false;
        /** order の全体の数（「N 番目 / 全体」の文に使う） */
        this.orderTotal = 0;
        /** @type {{ id: number, destIndex: number }[]} assign: ここまでに決めた行き先 */
        this.assigned = [];
    }

    /**
     * 通知 `effectRequest`（本人だけ）: 答えた後に、同じ人への次の要求が届いた。状態 27 にいる間だけ、画面を作り直す。
     *
     * @param {EffectRequest} request
     */
    onNewRequest(request) {
        if (this.args === null) {
            return;
        }
        this.args = { ...this.args, _private: request };
        this.answered = '';
        this.render(true);
    }

    /**
     * 通知 `effectPending`（全員）: 待ちの一覧が変わった。待ちの文（要求のない人・他の人）を出している間は、文を更新する。
     *
     * @param {{ playerId: number, sourceCardId: number, sourceCardNo: number }[]} pending
     */
    onNewPending(pending) {
        if (this.args === null) {
            return;
        }
        this.args = { ...this.args, pending };
        if (this.signature === '') {
            this.showOthers();
        }
    }

    /**
     * @param {{ pending?: { playerId: number, sourceCardId: number, sourceCardNo: number }[], _private?: EffectRequest }} args
     * @param {boolean} isCurrentPlayerActive
     */
    onEnteringState(args, isCurrentPlayerActive) {
        this.args = args;
        this.render(isCurrentPlayerActive);
    }

    /**
     * 状態に入った直後は、サーバーがまだ本人をアクティブにしていないことがある（setPlayersMultiactive は入場後）。
     * 同じ人に次の要求が出たときも、新しい args でここ（または onEnteringState）が呼ばれる。
     *
     * @param {{ pending?: { playerId: number, sourceCardId: number, sourceCardNo: number }[], _private?: EffectRequest } | undefined} args
     * @param {boolean} isCurrentPlayerActive
     */
    onPlayerActivationChange(args, isCurrentPlayerActive) {
        if (args !== undefined && args !== null && (args.pending !== undefined || args._private !== undefined)) {
            this.args = args;
        }
        this.render(isCurrentPlayerActive);
    }

    /**
     * @param {unknown} _args
     * @param {boolean} _isCurrentPlayerActive
     */
    onLeavingState(_args, _isCurrentPlayerActive) {
        this.teardown();
        this.signature = '';
        this.answered = '';
        this.args = null;
    }

    /** @param {boolean} active */
    render(active) {
        const mine = this.args?._private;
        const request = mine !== undefined && mine !== null && typeof mine.type === 'string' ? mine : null;
        if (active && request !== null) {
            const signature = JSON.stringify(request);
            if (signature === this.answered) {
                return;
            }
            if (signature === this.signature) {
                return;
            }
            this.teardown();
            this.signature = signature;
            this.request = request;
            this.build(request);
            return;
        }
        this.teardown();
        this.signature = '';
        this.showOthers();
    }

    /** 要求のない人・他の人: 誰を待っているか（公開の pending）を文と発動元のカードの強調で示す */
    showOthers() {
        const me = int(this.bga.players.getCurrentPlayerId());
        const others = (this.args?.pending ?? []).filter((p) => int(p.playerId) !== me);
        if (others.length === 0) {
            this.bga.statusBar.setTitle(_('Waiting for the other players'));
            return;
        }
        this.game.highlightCards(others.map((p) => int(p.sourceCardId)));
        if (others.length === 1) {
            this.bga.statusBar.setTitle(fmt(_('Waiting for ${player} to resolve ${card}'), {
                player: this.game.playerNameHtml(int(others[0].playerId)),
                card: this.game.cardNameOf(int(others[0].sourceCardNo)),
            }));
            return;
        }
        this.bga.statusBar.setTitle(fmt(_('Waiting for ${players} to resolve their card effects'), {
            players: others.map((p) => this.game.playerNameHtml(int(p.playerId))).join(', '),
        }));
    }

    /** @param {EffectRequest} request */
    build(request) {
        this.selected = [];
        this.groups = {};
        this.orderChosen = [];
        this.orderMode = false;
        this.assigned = [];
        switch (request.type) {
            case 'pick':
                this.buildPick(request);
                break;
            case 'confirm':
                this.buildConfirm(request);
                break;
            case 'assign':
                this.buildAssign(request);
                break;
            case 'order':
                this.buildOrder(request);
                break;
            default:
                this.buildUnsupported(request);
        }
    }

    /**
     * 文を作ってステータスバーに出す。`${card}`・`${count}` を置き換え、`${you}` は BGA が置き換える。
     *
     * @param {EffectRequest} request
     * @returns {{ title: string, button: string, skip: string }}
     */
    showTexts(request) {
        const texts = effectPromptTexts(request);
        this.bga.statusBar.setTitle(fmt(texts.title, {
            card: this.game.cardNameOf(int(request.source.cardNo)),
            count: int(request.max),
            position: this.orderChosen.length + 1,
            total: this.orderTotal,
        }));
        return texts;
    }

    /**
     * 行き先の名前（assign のボタン）。
     *
     * @param {string} dest
     * @returns {string}
     */
    destLabel(dest) {
        switch (dest) {
            case 'dock':
                return _('Dock');
            case 'banish':
                return _('Banish');
            case 'deckTop':
                return _('Top of deck');
            case 'deckBottom':
                return _('Bottom of deck');
            case 'sideways':
                return _('Turn the card in your dock sideways');
            default:
                return dest;
        }
    }

    /**
     * assign: 見たカード（候補）を 1 枚ずつ順に聞く。ステータスバーに「どこに置くか」の文、ボタンは行き先（最大 4 つ。その候補に選べない行き先は押せない）、
     * 聞いている 1 枚は選択パネルに本人にだけ見せる（場所の文字つき）。全部決めたら 1 回だけ actEffectAssign を送る。
     *
     * @param {EffectRequest} request
     */
    buildAssign(request) {
        const index = this.assigned.length;
        const candidates = request.candidates;
        if (index >= candidates.length) {
            this.send('actEffectAssign', { cardIds: this.assigned.map((a) => a.id), destIndexes: this.assigned.map((a) => a.destIndex) });
            return;
        }
        this.clearStep();
        this.request = request;
        const card = candidates[index];
        const texts = effectPromptTexts(request);
        this.bga.statusBar.setTitle(fmt(texts.title, {
            card: this.game.cardNameOf(int(card.cardNo)),
            position: index + 1,
            total: candidates.length,
        }));
        this.game.highlightCards([int(request.source.id)]);
        const label = candidates.length > 1 ? fmt(_('Card ${position} of ${total}'), { position: index + 1, total: candidates.length }) : _('Card to place');
        this.game.showPickPanel(label, [{ id: int(card.id), cardNo: int(card.cardNo), art: int(card.art), caption: this.placeTag(card) }], 1, () => {});
        this.game.choiceStock?.setSelectionMode('none'); // 見せるだけ（選ぶのは行き先のボタン）
        this.bga.statusBar.removeActionButtons();
        const forbidden = new Set(card.noDests ?? []);
        request.dests.forEach((dest, destIndex) => {
            this.bga.statusBar.addActionButton(
                this.destLabel(dest),
                () => {
                    this.assigned.push({ id: int(card.id), destIndex });
                    this.buildAssign(request);
                },
                { color: dest === 'banish' ? 'alert' : 'primary', disabled: forbidden.has(dest) },
            );
        });
    }

    /**
     * order: 並べ替える対象（`items` はカードの ID）を、1 回に 1 つずつ選ばせる（先頭が最初）。残りが 1 つになったら自動で最後にして、
     * 順の全体を 1 回だけ actEffectOrder で送る。1 つ選ぶ画面は pick と同じ部品（盤面で直接、見えないカードは選択パネル）。
     *
     * @param {EffectRequest} request
     */
    buildOrder(request) {
        this.orderMode = true;
        this.orderTotal = (request.items ?? []).length;
        this.orderStep(request);
    }

    /** @param {EffectRequest} request */
    orderStep(request) {
        const items = (request.items ?? []).map(int);
        const remaining = items.filter((id) => !this.orderChosen.includes(id));
        if (remaining.length <= 1) {
            this.send('actEffectOrder', { order: [...this.orderChosen, ...remaining] });
            return;
        }
        this.clearStep();
        /** @type {EffectRequest} */
        const step = {
            ...request,
            candidates: request.candidates.filter((c) => remaining.includes(int(c.id))),
            min: 1,
            max: 1,
            optional: false,
        };
        this.request = step;
        this.buildPick(step);
    }

    /** order で 1 つ選んだ。次の 1 つへ進む */
    orderPicked() {
        const request = this.request;
        const id = this.selected[0];
        if (request === null || id === undefined) {
            return;
        }
        this.orderChosen.push(int(id));
        this.orderStep(request);
    }

    /**
     * 知らない種類の要求（assign・order は I-68）: 文と発動元の強調だけ。操作は出さない。
     *
     * @param {EffectRequest} request
     */
    buildUnsupported(request) {
        this.bga.statusBar.removeActionButtons();
        this.bga.statusBar.setTitle(fmt(_('${you} must resolve ${card}'), { card: this.game.cardNameOf(int(request.source.cardNo)) }));
        this.game.highlightCards([int(request.source.id)]);
    }

    /**
     * 「する・しない」。対象のカード（候補。なければ発動元）を強調する。
     *
     * @param {EffectRequest} request
     */
    buildConfirm(request) {
        const texts = this.showTexts(request);
        const targets = request.candidates.length > 0 ? request.candidates.map((c) => int(c.id)) : [int(request.source.id)];
        this.game.highlightCards(targets);
        if (request.prompt === 'flipAmulet') {
            this.showFlipPreview(request);
        }
        this.bga.statusBar.removeActionButtons();
        this.bga.statusBar.addActionButton(texts.button, () => this.send('actEffectConfirm', { yes: true }), { color: 'primary' });
        this.bga.statusBar.addActionButton(texts.skip, () => this.send('actEffectConfirm', { yes: false }), { color: 'secondary' });
    }

    /**
     * A111 の確認（flipAmulet）で、お守りの今の面と裏返した後の面を選択パネルに並べる（見せるだけ。024 §4）。
     * 裏の面は cardInfo の amuletBack（サーバーが ABYSS の卓で渡す）。無ければ何も出さない（文とボタンだけ）。
     *
     * @param {EffectRequest} request
     */
    showFlipPreview(request) {
        const amulet = request.candidates[0];
        const back = amulet === undefined ? undefined : this.game.cardInfo[int(amulet.cardNo)]?.amuletBack;
        if (amulet === undefined || typeof back !== 'number' || back <= 0) {
            return;
        }
        this.game.showPickPanel(_('Amulet'), [
            { id: int(amulet.id), cardNo: int(amulet.cardNo), art: int(amulet.art), head: _('Now') },
            { id: -int(amulet.id), cardNo: back, art: int(amulet.art), head: _('After flipping') },
        ], 1, () => {});
        this.game.choiceStock?.setSelectionMode('none');
        this.cleanups.push(() => this.game.hideChoicePanel());
    }

    /**
     * 候補からカードを選ぶ。盤面に見えるカードだけなら領域の中で、見えないカードがあれば選択パネルで選ぶ。
     *
     * @param {EffectRequest} request
     */
    buildPick(request) {
        this.showTexts(request);
        const candidates = request.candidates;
        const max = Math.max(1, int(request.max));
        if (candidates.length > 0 && candidates.every((c) => EFFECT_DIRECT_ZONES.has(c.zone))) {
            this.game.highlightCards(candidates.some((c) => int(c.id) === int(request.source.id)) ? [] : [int(request.source.id)]);
            this.pickDirect(request, max);
        } else {
            this.game.highlightCards([int(request.source.id)]);
            this.pickInPanel(request, max);
        }
        this.renderPickButtons();
    }

    /**
     * 領域の中で直接選ぶ（準備場・整備場・探査列・探査山札の上）。max が 1 のときは単一の選択で、別の領域を選んだら前の選びを外す。
     *
     * @param {EffectRequest} request
     * @param {number} max
     */
    pickDirect(request, max) {
        const me = int(this.bga.players.getCurrentPlayerId());
        const area = this.game.areas[me];
        /** @type {Record<string, number[]>} */
        const byZone = {};
        for (const c of request.candidates) {
            (byZone[c.zone] ??= []).push(int(c.id));
        }
        /** 領域の選びが変わった。max が 1 なら、ほかの領域の選びを外す。 @param {string} zone @param {number[]} ids */
        const changed = (zone, ids) => {
            this.groups[zone] = ids;
            if (max === 1 && ids.length > 0) {
                for (const [other, clear] of Object.entries(this.clearers)) {
                    if (other !== zone) {
                        clear();
                        this.groups[other] = [];
                    }
                }
            }
            this.selected = Object.values(this.groups).flat();
            this.renderPickButtons();
        };
        for (const zone of ['prep', 'dock']) {
            const ids = byZone[zone];
            const stock = zone === 'prep' ? area?.prep : area?.dock;
            if (ids === undefined || stock === undefined) {
                continue;
            }
            if (zone === 'dock') {
                // 選べないカードが畳みで隠れないよう、整備場を全部並べる（022 §4-5）。終わったら畳み直す
                this.game.setDockExpanded(true);
                this.cleanups.push(() => this.game.setDockExpanded(false));
            }
            this.game.enableStockSelection(stock, ids, max, (selection) => changed(zone, selection));
            this.clearers[zone] = () => stock.unselectAll(true);
            this.cleanups.push(() => this.game.disableStockSelection(stock));
        }
        if (byZone.row !== undefined || byZone.unknown !== undefined) {
            // 探査列と Unknown（効果による獲得。Q559）は、同じ「探査場の選び」として扱う
            this.game.enableRowSelection([...(byZone.row ?? []), ...(byZone.unknown ?? [])], (id) => changed('row', id === null ? [] : [id]));
            this.clearers.row = () => {
                for (const stock of [...Object.values(this.game.rowStocks), this.game.unknownStock]) {
                    stock?.unselectAll(true);
                }
            };
            this.cleanups.push(() => this.game.disableRowSelection());
        }
        if (byZone.pile !== undefined) {
            const costs = new Set(byZone.pile.map((id) => -id));
            /** @type {{ element: HTMLElement, handler: () => void }[]} */
            const handlers = [];
            const paint = (/** @type {number | null} */ chosen) => {
                for (const cost of COSTS) {
                    setPileState(this.game, cost, cost === chosen ? 'selected' : costs.has(cost) ? 'selectable' : 'unselectable');
                }
            };
            paint(null);
            for (const cost of costs) {
                const element = this.game.exploreDecks[cost]?.getElement();
                if (element === undefined) {
                    continue;
                }
                const handler = () => {
                    const already = this.groups.pile?.[0] === -cost;
                    paint(already ? null : cost);
                    changed('pile', already ? [] : [-cost]);
                };
                element.addEventListener('click', handler);
                handlers.push({ element, handler });
            }
            this.clearers.pile = () => paint(null);
            this.cleanups.push(() => {
                for (const { element, handler } of handlers) {
                    element.removeEventListener('click', handler);
                }
                clearPileStates(this.game);
            });
        }
    }

    /**
     * 見えないカード（山札・デッキ全体・除外場）を、選択パネルに並べて選ぶ。場所ごとに段を分け、段ごとに見出し（場所の名前と枚数）を付ける（022 §8-2 の M02、024 §7）。
     *
     * @param {EffectRequest} request
     * @param {number} max
     */
    pickInPanel(request, max) {
        const zones = new Set(request.candidates.map((c) => c.zone));
        const label = zones.size === 1 && zones.has('void') ? _('The void') : zones.size === 1 && zones.has('deck') ? _('Cards in your deck') : _('Your cards');
        this.game.showPickPanel(label, request.candidates.map((c) => ({ id: int(c.id), cardNo: int(c.cardNo), art: int(c.art), zone: c.zone, caption: c.zone === 'dock' && c.sideways === true ? _('Sideways') : '' })), max, (ids) => {
            this.selected = ids;
            this.renderPickButtons();
        });
        this.cleanups.push(() => this.game.hideChoicePanel());
    }

    /**
     * assign の選択パネルで、カードの下（面の外）に出す場所の文字（色だけにしない）。
     *
     * @param {{ zone: string, sideways?: boolean }} candidate
     * @returns {string}
     */
    placeTag(candidate) {
        switch (candidate.zone) {
            case 'deck':
                return _('In deck');
            case 'prep':
                return _('In rig');
            case 'dock':
                return candidate.sideways === true ? _('In dock · Sideways') : _('In dock');
            case 'acquired':
                return _('Gained');
            case 'facedown':
                return _('Face down');
            case 'void':
                return _('In the void');
            default:
                return '';
        }
    }

    /** pick のボタン: 確定（選んだ枚数が条件を満たすまで灰）と、任意のとき「しない」（0 枚） */
    renderPickButtons() {
        const request = this.request;
        if (request === null) {
            return;
        }
        const texts = effectPromptTexts(request);
        const min = int(request.min);
        const max = Math.max(1, int(request.max));
        const skippable = request.optional === true || min === 0;
        const count = this.selected.length;
        const enough = Math.max(1, min);
        const ok = count >= enough && count <= max;
        const cardIds = [...this.selected];
        this.bga.statusBar.removeActionButtons();
        this.bga.statusBar.addActionButton(
            texts.button,
            () => {
                if (!ok) {
                    return;
                }
                if (this.orderMode) {
                    this.orderPicked();
                    return;
                }
                return this.send('actEffectPick', { cardIds });
            },
            { color: 'primary', disabled: !ok, tooltip: ok ? undefined : enough > 1 ? fmt(_('Select ${count} cards first'), { count: enough }) : _('Select a card first') },
        );
        if (skippable) {
            this.bga.statusBar.addActionButton(texts.skip, () => this.send('actEffectPick', { cardIds: [] }), { color: 'secondary' });
        }
    }

    /**
     * 答えを送る。成功したら、その要求の画面を片付けて待ちの文にする（同じ人に次の要求が出たら、新しい args で作り直す）。
     *
     * @param {string} action
     * @param {Record<string, unknown>} params
     */
    async send(action, params) {
        const signature = this.signature;
        await this.bga.actions.performAction(action, params);
        this.answered = signature;
        if (this.signature !== signature) {
            return; // 同じ人への次の要求（通知 effectRequest）が、答えの応答より先に届いて、もう画面を作り直している
        }
        this.teardown();
        this.signature = '';
        this.bga.statusBar.setTitle(_('Waiting for the other players'));
    }

    /** 画面に出したもの（選択・パネル・強調・ボタン・整備場の展開）を片付ける。要求・order と assign の途中経過は残す（次の 1 つへ進むとき） */
    clearStep() {
        for (const cleanup of this.cleanups.splice(0)) {
            cleanup();
        }
        this.clearers = {};
        this.groups = {};
        this.selected = [];
        this.bga.statusBar.removeActionButtons();
        this.game.hideChoicePanel();
        this.game.highlightCards([]);
    }

    /** 画面に出したもの（選択・パネル・強調・ボタン・整備場の展開）と要求を全部片付ける */
    teardown() {
        this.clearStep();
        this.request = null;
        this.orderChosen = [];
        this.orderMode = false;
        this.assigned = [];
    }
}

// ---------------------------------------------------------------------------
// 盤面の描画（I-08。仕様書 009 §7〜§11、007 §8・§10）
// ---------------------------------------------------------------------------

const BgaAnimations = await importEsmLib('bga-animations', '1.x');
const BgaCards = await importEsmLib('bga-cards', '1.x');

/**
 * 画面に出すカード 1 枚の情報。サーバーの `{ id, cardNo, art }` に表示用の項目を足したもの。
 * `id` が文字列のものは、山札の天辺などに使う偽のカード（裏面だけを描く）。
 *
 * @typedef {object} MjCard
 * @property {number | string} id
 * @property {number} cardNo カード番号。0 は裏面だけの偽カード
 * @property {number} art 絵柄番号（001〜003 は 1 以上。それ以外は 0）
 * @property {number} [stack] 準備場の重なり順（大きいほど前。本体は order × 2、付加カードは本体 + 1。新しいカードほど前）
 * @property {boolean} [sideways] 横向き（1 人だけドローしたカード）
 * @property {number | null} [attachedTo] 付加カードのとき、本体（カード番号 46）の ID
 * @property {boolean} [hasAttached] 付加カードを持つ本体か
 * @property {number} [slot] 探査場の列のスロット番号。0 が探査山札からいちばん遠い端（ROW_SLOT0_EDGE）
 * @property {number} [dockOf] 整備場のカードのとき、その持ち主のプレイヤー ID（ABYSS。022 §4）。このとき sideways は「整備場の横向き」（準備失敗の横向きとは別）
 * @property {number} [order] 整備場のカードの整備した順（小さいほど左。DockService の card_order）
 */

/**
 * プレイヤーごとの表示用の値（007 §8.2 の players[pid] と 007 §10 の countersUpdate）。
 *
 * @typedef {object} MjStats
 * @property {number} deckCount
 * @property {number} facedownCount
 * @property {number} acquiredCount
 * @property {number} prepCount
 * @property {boolean} prepFinished
 * @property {boolean} isHalved
 * @property {number} outputNow
 * @property {number | null} output
 * @property {number | null} fame
 * @property {number} [dockCount] 整備場の枚数（countersUpdate が運ぶ値の控え。画面の枚数は dockEntries から数える）
 */

/**
 * 拡大表示用のスプライトの寸法（scripts/lib/sprite-layout.mjs の SHEET_PLAN・ABYSS_SHEET_PLAN の zoom と同じ値。019 §3.4・022 §3-2。check-sprites.mjs が突き合わせる）。
 * 盤面のカードは盤面用の面（BOARD_FACE。023 §5）で、印刷の面のスプライトは拡大表示だけが使う。
 * 各シートは face index の範囲 [first, first + count) を、cols 列で左上から行ごとに詰める。
 * `set: 'abyss'` のシートは `img/abyss/` にあり（BGA は先読みしない）、ABYSS を使う卓（`gamedatas.options.abyss`）のときだけ読み込む（022 §3-3）。
 */
const ZOOM_SHEETS = [
    { set: 'standard', file: 'cards_zoom_start.webp', first: 0, count: 28, cols: 6, rows: 5 },
    { set: 'standard', file: 'cards_zoom_drift_a.webp', first: 28, count: 26, cols: 6, rows: 5 },
    { set: 'standard', file: 'cards_zoom_drift_b.webp', first: 54, count: 26, cols: 6, rows: 5 },
    { set: 'abyss', file: 'abyss/cards_zoom_abyss_a.webp', first: 80, count: 28, cols: 7, rows: 4 },
    { set: 'abyss', file: 'abyss/cards_zoom_abyss_b.webp', first: 108, count: 28, cols: 7, rows: 4 },
];

/**
 * ABYSS を使う卓か（`gamedatas.options.abyss === true`。setup が決める。021 §16）。使わない卓では ABYSS のシートを 1 枚も読み込まず、
 * ABYSS の face index のカードは裏面にする（022 §3-3）。サーバーが `options.abyss` を返すのは 021 の I-46 から（それまでは常に false）。
 */
let abyssEnabled = false;

/**
 * いま使う拡大用のシート（ABYSS のシートは ABYSS を使う卓のときだけ）。
 *
 * @param {'standard' | 'abyss'} [set] 指定すると、その set のシートだけ
 */
function activeZoomSheets(set) {
    return ZOOM_SHEETS.filter((s) => (set === undefined || s.set === set) && (s.set !== 'abyss' || abyssEnabled));
}

/** 裏面の face index（019 §3.2） */
/**
 * UI の文の中で名前を引数にして出すカードの typeId（PHP の `CardKey::typeId()` と同じ値。K-1）。
 * 名前は文字で書かず、`cardInfo` の名前（訳済み）を `${card}` に入れる（019 §8.1）。
 */
const CARD_TYPE_ID = Object.freeze({
    laserSight: 7,
    wideAreaRadar: 11,
    localMap: 13,
    memoryAlbum: 28,
    safetyLock: 29,
    bigBangSeed: 54,
});

const FACE_BACK = 27;

/**
 * 探査山札・列のコスト（昇順）。サーバーが返す `gamedatas.piles`・`rows` のキーから `setup` で決める（022 §5-1。R-01）。
 * コスト 10 を使わない卓は `[2, 4, 6, 8]` のまま（STANDARD と同じ 4 段）。
 *
 * @type {number[]}
 */
let COSTS = [2, 4, 6, 8];

/**
 * `gamedatas` の `piles`・`rows` のキーから、探査コストの一覧（昇順）を作る。キーが無い（古い形）ときは STANDARD の 4 段。
 *
 * @param {any} gamedatas
 * @returns {number[]}
 */
function exploreCostsOf(gamedatas) {
    const keys = new Set([...Object.keys(gamedatas.piles ?? {}), ...Object.keys(gamedatas.rows ?? {})].map(int).filter((c) => c > 0));
    return keys.size === 0 ? [2, 4, 6, 8] : [...keys].sort((a, b) => a - b);
}

/** 最も遠い探査山札のコスト（終了条件。STANDARD は 8、コスト 10 を使う卓は 10）。 */
function farthestCost() {
    return COSTS[COSTS.length - 1];
}

/**
 * 探査山札の選択状態の見た目を 1 つに決める（冪等）。他の状態のクラスは必ず外す。
 *
 * @param {Game} game
 * @param {number} cost
 * @param {'selectable' | 'unselectable' | 'selected' | 'none'} state
 */
function setPileState(game, cost, state) {
    const classes = { selectable: 'mj-selectable', unselectable: 'mj-unselectable', selected: 'mj-selected' };
    const element = game.exploreDecks[cost].getElement();
    element.classList.remove('mj-selectable', 'mj-unselectable', 'mj-selected');
    if (state === 'selected') {
        element.classList.add('mj-selectable', 'mj-selected');
    } else if (state !== 'none') {
        element.classList.add(classes[state]);
    }
}

/** 全探査山札の選択状態の見た目を消す。 @param {Game} game */
function clearPileStates(game) {
    for (const cost of COSTS) {
        setPileState(game, cost, 'none');
    }
}

/**
 * 効果テキストの {key} に対応するアイコンの CSS 名（icons.webp のセル。minimumjourney.css の mj-icon-*）。
 * 本文のキーはサーバーの CardTexts.php と一致させる。
 */
const TEXT_ICONS = /** @type {Record<string, string>} */ ({
    power: 'power', fame: 'fame', cost: 'cost', earth: 'earth', solar: 'solar', milky: 'galaxy',
    virgo: 'virgo', laniakea: 'laniakea', unknown: 'unknown', charm: 'charm', flag: 'flag', crew: 'crew',
});

/**
 * 効果文のトークン（revision の英語の `[Power]` の形。019 §5.4）→ 用語（termLabels のキー）か発動条件（triggerLabels のキー）。
 * 文中アイコンは icons_inline.webp の `.mj-ti-<トークンをケバブケースにした名前>`（scripts/lib/sprite-layout.mjs の INLINE_ICON_NAMES）。
 * 表に無いトークンは文字のまま残す（preview:check が「未登録のトークン」として失敗にする）。
 */
const FACE_TOKENS = /** @type {Record<string, { term?: string, trigger?: string }>} */ ({
    Power: { term: 'power' }, Cost: { term: 'cost' }, Fame: { term: 'fame' },
    Earth: { term: 'earth' }, Solar: { term: 'solar' }, MilkyWay: { term: 'milky' }, Virgo: { term: 'virgo' },
    Laniakea: { term: 'laniakea' }, Unknown: { term: 'unknown' }, Amulet: { term: 'charm' },
    Flag: { term: 'flag' }, Crew: { term: 'crew' },
    OnDraw: { trigger: 'draw' }, PowerChange: { trigger: 'power-change' }, FameChange: { trigger: 'fame-change' },
    Exploring: { trigger: 'exploring' }, ExploreStart: { trigger: 'explore-start' },
    // ABYSS（022 §3-5）。[Docked] は発動条件の「整備中」、[ReturnDock] は帰還整備の印（発動条件ではないが、同じ「アイコン + 名前」の形）
    Abyss: { term: 'abyss' }, Ship: { term: 'ship' },
    OnGain: { trigger: 'gain' }, OnBanish: { trigger: 'banish' }, OnDock: { trigger: 'dock' }, OnReturn: { trigger: 'return' },
    ReturnDock: { trigger: 'return-dock' }, Docked: { trigger: 'maintaining' },
});

/**
 * 発動条件（カード定義の trigger）→ 凡例の行に出す文中アイコンの名前（INLINE_ICON_NAMES）。
 * 'return-dock' は帰還整備の印（カードの属性）。準備中（preparing）のアイコンは無い（revision の icon_tokens.csv に無い）ので、名前だけで出す。
 */
const FACE_TRIGGER_ICONS = /** @type {Record<string, string>} */ ({
    draw: 'OnDraw', 'power-change': 'PowerChange', 'fame-change': 'FameChange', gain: 'OnGain', exploring: 'Exploring', 'explore-start': 'ExploreStart',
    return: 'OnReturn', banish: 'OnBanish', dock: 'OnDock', maintaining: 'Docked', 'return-dock': 'ReturnDock',
});

/**
 * カード面の文字の層の位置と書式（019 §4.3・§4.9）。設計寸法 756×1056 の px。
 * scripts/data/revised-source.json の layoutCommon（revision の layout.json の、全カード共通の値）と同じ内容にする（check-sprites.mjs が突き合わせる）。
 * font は印刷の組み方で、画面では Barlow Semi Condensed の 1 ファミリーで組む（019 U-19）。
 */
const FACE_LAYOUT = {
    name: { x: 225.6, y: 35.4, w: 432, h: 58.8, mid_y: 64.8, align: 'center' },
    text1: { x: 360, y: 654.6, w: 343.2, h: 136.5, mid_y: 722.9, align: 'left' },
    text2: { x: 360, y: 824.7, w: 343.2, h: 136.5, mid_y: 892.9, align: 'left' },
    flavor: { x: 39.6, y: 989.4, w: 513.6, h: 37.8, mid_y: 1008, align: 'left' },
    aff: {
        x: 172.8,
        y: 561.8,
        w: 366.6,
        h: 18.6,
        baseline_y: 580.5,
        size_px: 25.2,
        letter_spacing_px: 1.68,
        halo_px: 5.4,
    },
    affColors: {
        'SOLAR SYSTEM': { color: '#120E18', halo: '#EE5739' },
        'MILKY WAY': { color: '#120E18', halo: '#EFC02B' },
        'VIRGO CLUSTER': { color: '#120E18', halo: '#1EC789' },
        LANIAKEA: { color: '#120E18', halo: '#9777FB' },
        UNKNOWN: { color: '#DBD5C9', halo: '#2D2C34' },
        AMULET: { color: '#120E18', halo: '#EDECE8' },
        EARTH: { color: '#120E18', halo: '#3AA5F1' },
        ABYSS: { color: '#120E18', halo: '#CD864B' },
    },
    styles: {
        name: { font: 'Barlow Semi Condensed', weight: 800, color: '#1A1C22', size_px: 48.69, min_px: 33.87 },
        text: {
            font: 'Barlow Semi Condensed',
            weight: 500,
            color: '#1A1C22',
            size_px: 33.87,
            line_height_em: 1.17,
            padding_y_px: 3.6,
        },
        inline_icon: { size_em: 1.1, gap_em: 0.08, center_above_baseline_em: 0.34 },
        flavor: { font: 'Spectral', weight: 600, style: 'italic', color: '#F0ECDF', size_px: 25.4, min_px: 21.17 },
        aff: { font: 'Chakra Petch', weight: 700 },
        word: { font: 'Tektur', weight: 800, color: '#F0ECDF' },
    },
};

/** 文字の層の設計寸法（文字なしの画像の寸法。scripts/lib/sprite-layout.mjs の FACE_DESIGN と同じ） */
const FACE_DESIGN = { w: 756, h: 1056 };

/** 拡大表示の、画面上の字の大きさの下限（px。019 §6.1・U-12）。これを下回る層は作らず、全文を拡大表示の下の欄に出す。盤面のカードには当てはめない（019 §6.1b。2026-12-14 に作者の指摘で変更） */
const FACE_TEXT_MIN = { name: 10, fx: 10, flavor: 9, aff: 9, word: 9 };

/** 枠に収めるための縮め方の段階（019 §4.5。大きい方から試す。値は既定の大きさに掛ける倍率） */
const FACE_FIT_STEPS = {
    name: [1, 0.88, 0.78, 0.7],
    fx: [1, 0.92, 0.84, 0.76],
    flavor: [1, 0.88, 0.78],
    aff: [1, 0.85, 0.7],
};

/**
 * 盤面用の面（023 §5）。盤面のカードの表を、印刷の面のスプライトの縮小ではなく、BGA 用に作り直した面（HTML・CSS）で出す。
 * 面の単位は幅 400 × 高さ 480（縦横比 1:1.2）。位置・大きさ・色は src/minimumjourney.css の「盤面用の面」の節が持つ（`mj-bf` の接頭辞）。
 * シートは絵（原画。420×280 のセル）と効果の面（発動条件・優先度の点・式。背景は透明。560×410 のセル。面の (109, 269) に 280×205 で置く）。
 * 拡大表示（.mj-zoom）は印刷の面のまま変えない。
 */
const BOARD_FACE = {
    /** 名前の字の大きさ（面の単位）と、名前の箱の幅（左 80・右の余白 14 を除いた幅）、入らないときの縮め方の段階 */
    nameSize: 36,
    nameWidth: 306,
    nameSteps: [1, 0.9, 0.8, 0.72],
    /** 絵と効果の面のシート（scripts/lib の素材の作り方と同じ値。face index の範囲 [first, first + count) を cols 列で左上から詰める） */
    sheets: {
        art: [
            { set: 'standard', file: 'cards_art.webp', first: 0, count: 80, cols: 9, rows: 9 },
            { set: 'abyss', file: 'abyss/cards_art_abyss.webp', first: 80, count: 56, cols: 8, rows: 7 },
        ],
        panel: [
            { set: 'standard', file: 'cards_panel.webp', first: 28, count: 56, cols: 7, rows: 8 },
            { set: 'abyss', file: 'abyss/cards_panel_abyss.webp', first: 80, count: 56, cols: 7, rows: 8 },
        ],
    },
    /** 効果の面（STANDARD）のシートの先頭から、face − first のセルを持つ face の数（残りのセル 52〜55 は、下の例外とあき）。ABYSS の face（80〜）は別のシート */
    panelFaces: 52,
    /** 効果の面（STANDARD）の例外のセル: お守り 2 種（face 25 = Safe Voyage Charm、26 = Ward Charm）はセル 52・53（scripts/lib/sprite-layout.mjs の BOARD_PANEL_EXTRA_CELLS） */
    panelExtraCells: /** @type {Record<number, number>} */ ({ 25: 52, 26: 53 }),
    back: 'card_back.webp',
    /** 所属のアイコンのシート（card_symbols.webp。112×112 を 8 列 × 1 行。色のついた角丸の地も絵に入っている）。順は固定。所属が複数のカードは文中アイコンの common（今の面と同じ扱い） */
    symbols: { file: 'card_symbols.webp', order: ['EARTH', 'SOLAR_SYSTEM', 'MILKY_WAY', 'VIRGO_CLUSTER', 'LANIAKEA', 'UNKNOWN', 'AMULET', 'ABYSS'] },
};

/**
 * face index → 盤面用の面のシートと、その中の列・行。シートが持たない face index（効果の面の無い初期カードなど）は null。
 *
 * @param {'art' | 'panel'} kind
 * @param {number} faceIndex
 * @returns {{ file: string, cols: number, rows: number, col: number, row: number } | null}
 */
function boardSheetCell(kind, faceIndex) {
    const extra = kind === 'panel' ? BOARD_FACE.panelExtraCells[faceIndex] : undefined;
    const sheet = BOARD_FACE.sheets[kind].find((x) => (extra !== undefined ? x.set === 'standard' : faceIndex >= x.first && faceIndex < x.first + (kind === 'panel' && x.set === 'standard' ? BOARD_FACE.panelFaces : x.count)) && (x.set !== 'abyss' || abyssEnabled));
    if (sheet === undefined) {
        return null;
    }
    const n = extra ?? faceIndex - sheet.first;
    return { file: sheet.file, cols: sheet.cols, rows: sheet.rows, col: n % sheet.cols, row: Math.floor(n / sheet.cols) };
}

/** カード面の文字の書体（BGA は src/fonts/ のファイル名から family を作る。019 §4.4）。字が無い言語はブラウザの代替で組む */
const FACE_FONT_CHECKS = ['500 16px "barlow semi condensed"', 'bold 16px "barlow semi condensed"'];

/**
 * 用語の翻訳（呼ぶたびに _() を通す。翻訳の読み込み後に使うため関数にしている）。
 * 用語は docs/publishing/game-description.md と合わせる。
 *
 * @returns {Record<string, string>}
 */
function termLabels() {
    return {
        power: _('Power'),
        fame: _('Fame'),
        cost: _('Cost'),
        earth: _('Earth'),
        solar: _('Solar System'),
        milky: _('Milky Way'),
        virgo: _('Virgo Cluster'),
        laniakea: _('Laniakea'),
        unknown: _('Unknown'),
        charm: _('Amulet'),
        flag: _('Flag'),
        crew: _('Crew'),
        abyss: _('Abyss'),
        ship: _('Ship'),
    };
}

/**
 * 発動条件のラベル（カード定義の trigger → 翻訳した文字列と CSS 名）。
 *
 * @returns {Record<string, { label: string, css: string }>}
 */
function triggerLabels() {
    return {
        draw: { label: _('On Draw'), css: 'draw' },
        'power-change': { label: _('Power Change'), css: 'power' },
        'fame-change': { label: _('Fame Change'), css: 'fame' },
        gain: { label: _('On Gain'), css: 'acquire' },
        exploring: { label: _('Exploring'), css: 'during' },
        'explore-start': { label: _('Explore Start'), css: 'explore' },
        return: { label: _('On Return'), css: 'return' },
        banish: { label: _('On Banish'), css: 'banish' },
        dock: { label: _('On Dock'), css: 'dock' },
        maintaining: { label: _('Docked'), css: 'docked' },
        preparing: { label: _('Prepping'), css: 'prepping' },
        'return-dock': { label: _('Return Dock'), css: 'return-dock' },
    };
}

/**
 * @param {string} text
 * @returns {string}
 */
function escapeHtml(text) {
    return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

/**
 * アイコン付きの用語（アイコンにはアクセシブルな名前を付け、用語の文字も並べる）。
 *
 * @param {string} key TEXT_ICONS のキー
 * @param {boolean} [withLabel]
 * @returns {string}
 */
function termHtml(key, withLabel = true) {
    const label = escapeHtml(termLabels()[key] ?? key);
    const icon = `<span class="mj-icon mj-icon-${TEXT_ICONS[key] ?? key}" role="img" aria-label="${label}"></span>`;
    return withLabel ? `<span class="mj-term">${icon}${label}</span>` : icon;
}

/**
 * 同点処理の内訳（`finalSummaries[id]` と、通知 finalScore の値から組む）。深淵の枚数は ABYSS の卓だけ。
 *
 * @typedef {object} TieSummary
 * @property {boolean} unknown
 * @property {number} laniakea
 * @property {number} virgo
 * @property {number} milkyWay
 * @property {number} solar
 * @property {number} earth
 * @property {number} [abyss] 深淵を持つカードの枚数（少ない人が上。021 §6-8。まだサーバーが届けないときは undefined）
 */

/**
 * `finalSummaries[id]` を画面の形にする。深淵の枚数は、平らな `abyss` と、`symbols.abyss`（021 §16 の書き方）のどちらでも受ける。
 *
 * @param {any} raw
 * @returns {TieSummary | undefined}
 */
function toTieSummary(raw) {
    if (raw === undefined || raw === null) {
        return undefined;
    }
    const abyss = raw.abyss ?? raw.symbols?.abyss;
    const symbol = (/** @type {string} */ key) => int(raw[key] ?? raw.symbols?.[key] ?? 0);
    return {
        unknown: raw.unknown === true,
        laniakea: symbol('laniakea'),
        virgo: symbol('virgo'),
        milkyWay: symbol('milkyWay'),
        solar: symbol('solar'),
        earth: symbol('earth'),
        ...(abyss === undefined || abyss === null ? {} : { abyss: int(abyss) }),
    };
}

/** 深淵のアイコン（文中アイコンの面。読み上げの名前つき） */
function abyssIconHtml() {
    const label = escapeHtml(termLabels().abyss);
    return `<span class="mj-ti mj-ti-abyss" role="img" aria-label="${label}"></span>`;
}

/** トークン名 → CSS のクラス名（PowerChange → power-change。sprite-layout.mjs の inlineIconClass と同じ） */
function faceTokenClass(/** @type {string} */ token) {
    return token.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase();
}

/**
 * トークンの読み上げ用の名前（用語・発動条件の翻訳）。
 *
 * @param {string} token FACE_TOKENS のキー
 * @returns {string}
 */
function faceTokenLabel(token) {
    const entry = FACE_TOKENS[token];
    if (entry.term !== undefined) {
        return termLabels()[entry.term] ?? token;
    }
    return triggerLabels()[entry.trigger ?? '']?.label ?? token;
}

/**
 * 文中アイコン（icons_inline.webp の 1 つ）。アクセシブルな名前を付ける。
 *
 * @param {string} token INLINE_ICON_NAMES の名前
 * @param {string} label
 * @returns {string} HTML
 */
function faceIconHtml(token, label) {
    return `<span class="mj-ti mj-ti-${faceTokenClass(token)}" data-mj-token="${token}" role="img" aria-label="${escapeHtml(label)}"></span>`;
}

/**
 * 凡例の行（拡大表示の下の欄）の、発動条件の部分（022 §3-5）。アイコン（文中アイコンの名前と読み上げ用の名前）と、翻訳した名前。
 * 整備中の効果は「Docked のアイコン + 中の発動条件のアイコン」の 2 つ組で、名前は `Docked (On Draw)`。中の発動条件が無い（ずっと働く）ものは `Docked (always)`。
 *
 * @param {{ trigger: string, dockedInner?: string | null }} effect cardInfo の効果 1 件
 * @returns {{ icons: { token: string, label: string }[], label: string }}
 */
function triggerLegendParts(effect) {
    const labels = triggerLabels();
    /** @param {string} key */
    const labelOf = (key) => labels[key]?.label ?? key;
    /** @param {string} key */
    const iconOf = (key) => (FACE_TRIGGER_ICONS[key] === undefined ? [] : [{ token: FACE_TRIGGER_ICONS[key], label: labelOf(key) }]);
    if (effect.trigger !== 'maintaining') {
        return { icons: iconOf(effect.trigger), label: labelOf(effect.trigger) };
    }
    const inner = effect.dockedInner ?? null;
    return {
        icons: [...iconOf('maintaining'), ...(inner === null ? [] : iconOf(inner))],
        label: inner === null ? _('Docked (always)') : fmt(_('Docked (${trigger})'), { trigger: labelOf(inner) }),
    };
}

/**
 * 効果文を HTML にする（019 §4.6）。翻訳の**後**に、[Power] などのトークンを文中アイコンに差し替える（他の文字は全て無害化する）。
 * トークンとその前後の記号（"[Power])." など）は、アイコンだけが行末に残らないよう折り返さない。空白と「/」の後ろでは折り返せる。
 *
 * @param {string} text
 * @returns {string}
 */
function effectTextHtml(text) {
    return escapeHtml(text).replace(/([!-.0-~]*\[\w+\][!-.0-~]*)|\//g, (whole, cluster) => {
        if (cluster === undefined) {
            return '/<wbr>';
        }
        const inner = cluster.replace(/\[(\w+)\]/g, (/** @type {string} */ token, /** @type {string} */ name) => (
            Object.hasOwn(FACE_TOKENS, name) ? faceIconHtml(name, faceTokenLabel(name)) : token
        ));
        return `<span class="mj-w">${inner}</span>`;
    });
}

/**
 * 効果文を読み上げ用の文字にする。トークンは用語の語に置き換える（019 §4.8）。
 *
 * @param {string} text
 * @returns {string}
 */
function plainEffectText(text) {
    return text.replace(/\[(\w+)\]/g, (whole, name) => (Object.hasOwn(FACE_TOKENS, name) ? faceTokenLabel(name) : whole));
}

/**
 * 文字の層の所属名（シンボル ID → 翻訳した英名と、FACE_LAYOUT.affColors のキー）。カードには全部大文字で出す。
 *
 * @returns {Record<string, { label: string, color: string }>}
 */
function faceAffLabels() {
    return {
        EARTH: { label: _('Earth'), color: 'EARTH' },
        SOLAR_SYSTEM: { label: _('Solar System'), color: 'SOLAR SYSTEM' },
        MILKY_WAY: { label: _('Milky Way'), color: 'MILKY WAY' },
        VIRGO_CLUSTER: { label: _('Virgo Cluster'), color: 'VIRGO CLUSTER' },
        LANIAKEA: { label: _('Laniakea'), color: 'LANIAKEA' },
        ABYSS: { label: _('Abyss'), color: 'ABYSS' },
        UNKNOWN: { label: _('Unknown'), color: 'UNKNOWN' },
        AMULET: { label: _('Amulet'), color: 'AMULET' },
    };
}

/**
 * 効果アイコンの式の中の語（019 §4.9。cardInfo.words の text → 翻訳した語）。`R≧2` の記号は訳さない。
 *
 * @returns {Record<string, string>}
 */
function faceWordLabels() {
    return {
        FIRST: _('FIRST'), LAST: _('LAST'), MIN: _('MIN'), 'R≧2': _('R≧2'), ONLY: _('ONLY'), WAIT: _('WAIT'), MUST: _('MUST'), COPY: _('COPY'),
        ANY: _('ANY'), MAX: _('MAX'),
    };
}

/**
 * 文字の層の 1 つ分の要素を作る（設計寸法 756×1056 の px。019 §4.3）。位置・書式は FACE_LAYOUT。
 * 1 行の層（名前・フレーバー・所属名・語）は、大文字の高さの中心を指定の高さに置く（Barlow は大文字の中心が行の箱の中心より 0.05em 下）。
 *
 * @param {'name' | 'fx1' | 'fx2' | 'flavor' | 'aff' | 'word'} kind
 * @param {{ text?: string, html?: string, color?: string, affColor?: string, size?: number, x?: number, y?: number }} content
 *   text: 文字、html: 効果文の HTML、size: 語の大きさ、x・y: 語の中心、affColor: affColors のキー
 * @param {number} f 縮める倍率（FACE_FIT_STEPS）
 * @param {number} [lines] 効果文を切るときの行数（clipped のとき）
 * @param {string} [lang]
 * @returns {HTMLElement}
 */
function faceLayerEl(kind, content, f, lines, lang) {
    const L = FACE_LAYOUT;
    const el = document.createElement('div');
    el.className = `mj-ft mj-ft-${kind}`;
    if (lang !== undefined && lang !== '') {
        el.lang = lang;
    }
    const set = (/** @type {Record<string, string>} */ style) => Object.assign(el.style, style);
    const px = (/** @type {number} */ n) => `${Number(n.toFixed(2))}px`;
    if (kind === 'name' || kind === 'flavor') {
        const rect = kind === 'name' ? L.name : L.flavor;
        const style = kind === 'name' ? L.styles.name : L.styles.flavor;
        set({ left: px(rect.x), top: px(rect.mid_y - rect.h / 2), width: px(rect.w), height: px(rect.h), fontSize: px(style.size_px * f), color: style.color });
    } else if (kind === 'fx1' || kind === 'fx2') {
        const rect = kind === 'fx1' ? L.text1 : L.text2;
        set({
            left: px(rect.x), top: px(rect.mid_y - rect.h / 2), width: px(rect.w), height: px(rect.h), fontSize: px(L.styles.text.size_px * f),
            color: L.styles.text.color, paddingTop: px(L.styles.text.padding_y_px), paddingBottom: px(L.styles.text.padding_y_px),
        });
    } else if (kind === 'aff') {
        // 縁（halo）が箱の外にはみ出すので、箱を縁の太さぶん広げて、字は元の位置に置く。大文字の中心 = ベースライン − 0.35em
        const pad = Math.ceil(L.aff.halo_px);
        const size = L.aff.size_px * f;
        const colors = L.affColors[/** @type {keyof typeof L.affColors} */ (content.affColor ?? 'EARTH')] ?? L.affColors.EARTH;
        const mid = L.aff.baseline_y - 0.35 * size;
        set({
            left: px(L.aff.x - pad), top: px(mid - L.aff.h / 2 - pad), width: px(L.aff.w + pad * 2), height: px(L.aff.h + pad * 2),
            fontSize: px(size), color: colors.color, letterSpacing: px(L.aff.letter_spacing_px * f), paddingLeft: px(pad), paddingRight: px(pad),
        });
        el.style.setProperty('--mj-halo', colors.halo);
        el.style.setProperty('--mj-halo-w', px(L.aff.halo_px));
    } else {
        set({ left: px(content.x ?? 0), top: px(content.y ?? 0), fontSize: px(content.size ?? 0), color: L.styles.word.color });
    }
    if (kind === 'fx1' || kind === 'fx2') {
        const p = document.createElement('p');
        p.innerHTML = content.html ?? '';
        if (lines !== undefined) {
            p.classList.add('mj-ft-clamp');
            p.style.setProperty('--mj-lines', String(lines));
        }
        el.appendChild(p);
    } else {
        const span = document.createElement('span');
        span.textContent = content.text ?? '';
        el.appendChild(span);
    }
    return el;
}

/** 通知で受ける値を整数にそろえる（PHP から文字列で来ることがある。009 §10） */
const int = (/** @type {unknown} */ v) => Number(v);

/**
 * face index → 拡大用のシートと列・行（sprite-layout.mjs の faceCell と同じ規則。019 §3.3）。未知の face index は裏面にする。
 *
 * @param {number} faceIndex
 * @returns {{ file: string, cols: number, rows: number, col: number, row: number }}
 */
function zoomFaceCell(faceIndex) {
    const sheets = activeZoomSheets();
    const found = sheets.find((s) => faceIndex >= s.first && faceIndex < s.first + s.count)
        ?? sheets.find((s) => FACE_BACK >= s.first && FACE_BACK < s.first + s.count) ?? sheets[0];
    const n = (faceIndex >= found.first && faceIndex < found.first + found.count ? faceIndex : FACE_BACK) - found.first;
    return { file: found.file, cols: found.cols, rows: found.rows, col: n % found.cols, row: Math.floor(n / found.cols) };
}

/**
 * 探査場の列の規定枚数（001 §3。3 人 3/3/2/2、4 人 4/3/2/2。5〜6 人は 016 §3-9）。
 *
 * @param {number} playerCount
 * @returns {Record<number, number>}
 */
function defaultRowQuota(playerCount) {
    // 016 §3-9。3 人 3/3/2/2、4 人 4/3/2/2、5 人 4/4/3/2、6 人 5/4/3/2（コスト 10 はどれも 2）
    return {
        2: playerCount >= 6 ? 5 : playerCount >= 4 ? 4 : 3,
        4: playerCount >= 5 ? 4 : 3,
        6: playerCount >= 5 ? 3 : 2,
        8: 2,
        10: 2,
    };
}

/**
 * 1 人分の領域（山札、裏向きの山、準備場、獲得カード、お守り）の部品。
 *
 * @typedef {object} PlayerArea
 * @property {HTMLElement} root
 * @property {any} deck Deck
 * @property {any} facedown Deck
 * @property {any} prep LineStock
 * @property {any} acquired AllVisibleDeck
 * @property {any} charm LineStock
 * @property {any} [dock] 整備場の LineStock（ABYSS を使う卓だけ。022 §4。畳んだときは見える 5 枚だけを持つ）
 * @property {HTMLElement} [dockWrap] 整備場の見出しとカードを包む要素（0 枚のとき隠す）
 * @property {HTMLElement} facedownWrap 裏向きの山を包む要素（0 枚のとき隠す）
 * @property {HTMLElement} charmWrap お守りを包む要素（所持者だけ表示）
 * @property {HTMLElement} acquiredWrap 獲得カードを包む要素（1 枚以上のときだけ表示）
 */

/*
 * 画面構成の寸法（013 §3.2）。ここの値は src/minimumjourney.css と一致させる。CSS を変えたらここも直すこと（逆も同じ）。
 *   MAT_CHROME   .mj-mat の padding 10px × 2 + border 1px × 2
 *   SLOT_GAP     .mj-row と .mj-row-slots の gap
 *   ROW_GAP      .mj-explore の行の gap
 *   PLAYER_GAP   .mj-players の gap
 *   TABLE_GAP    広い配置の .mj-table の gap（探査場と自分の領域の間）
 *   PLAYER_EXTRA .mj-player の幅 = カード幅 × 1.5 + この値（山札と裏向きの山の間の gap 6px + MAT_CHROME）
 *   BOARD_PAD    .mj-board の左右の padding
 *   BOARD_MAX    .mj-board の max-width
 */
const MAT_CHROME = 22;
const SLOT_GAP = 6;
const ROW_GAP = 12;
const PLAYER_GAP = 12;
const TABLE_GAP = 24;
const PLAYER_EXTRA = 28;
const BOARD_PAD = 8;
const BOARD_MAX = 1600;
/** 縦スクロールバーの出入り（15〜20px）で配置が行き来しないための余裕（px） */
const LAYOUT_HYSTERESIS = 24;
const LAYOUT_RANK = { narrow: 0, standard: 1, wide: 2 };
/** カード幅の上限・下限（px）。CARD_MAX は標準・狭い配置と、広い配置のほかのプレイヤーの領域（cS）の上限 */
const CARD_MAX = 120;
/**
 * 広い配置の大きいカード幅 cL（探査場・自分の領域・選択・一覧）。cL = min(CARD_MAX_WIDE, 幅の上限 cW, max(CARD_FLOOR_WIDE, 高さの上限 cH))（023 §3）。
 * cW が CARD_MIN_WIDE 未満なら広い配置にしない。
 */
const CARD_MIN_WIDE = 108;
const CARD_FLOOR_WIDE = 110;
const CARD_MAX_WIDE = 220;
/** 盤面のカードの高さ ÷ 幅（盤面用の面は 400×480。023 §5.1。minimumjourney.css の --mj-aspect と一致させる）。拡大表示だけ印刷の面の 400×559 */
const CARD_ASPECT = 1.2;
/** 広い配置の探査場の右の列（未確認帯域・除外場）と、探査コスト 8 と 10 の段の間の間隔（.mj-explore の column-gap と一致させる） */
const SIDE_GAP = 12;
/** 広い配置の除外場の専用の列のカード幅 cV = round(0.6 × cL)（024 §1.2）。整備場のカード幅 dw = max(55, round(0.6c))（024 §3.2） */
const VOID_COLUMN_RATIO = 0.6;
const DOCK_WIDE_MIN = 55;
/** 除外場の列の、見出しのボタンとカードの間隔（minimumjourney.css の .mj-void-wrap の gap と一致させる） */
const VOID_COLUMN_GAP = 4;
/** 広い配置のほかのプレイヤーの領域（cS）とゲーム終了後の一覧の下限（上限は CARD_MAX） */
const CARD_MIN_SMALL = 80;
/** 広い配置の探査山札（裏向きの山）の、カード幅に対する倍率（minimumjourney.css の .mj-pile-wrap と一致させる） */
const EXPLORE_PILE_WIDE = 0.5;
const CARD_MIN_STANDARD = 96;
const CARD_MIN_NARROW = 48;
/** 5〜6 人で 1 段の最大スロット数が 5 以上（6 人のコスト 2）のとき、360 px で収めるための狭い配置の下限（022 §6-3・U-04） */
const CARD_MIN_NARROW_ROW5 = 44;
/** 帰還で山札へ集めるカードのうち、一度に動かして見せる枚数の上限（022 §6-5・U-12） */
const GATHER_ANIMATION_MAX = 40;

/**
 * @typedef {object} LayoutResult
 * @property {'wide' | 'standard' | 'narrow'} layout
 * @property {number} cardWidth カード幅 cL（探査場・自分の領域・選択・一覧。標準・狭いでは全部のカード）
 * @property {number} cols プレイヤーの列の数
 * @property {number} smallWidth ほかのプレイヤーの領域・終了後の一覧のカード幅 cS（広い配置だけ cL と違う。標準・狭いは cardWidth と同じ）
 */

/**
 * 探査場の段ごとのスロット数（広い配置の幅の計算に使う）。
 *
 * @typedef {object} ExploreSlots
 * @property {number} top 探査コスト 2・4・6 の段の最大スロット数（右の列の左に並ぶ段）
 * @property {number} s8 探査コスト 8 の段のスロット数
 * @property {number} s10 探査コスト 10 の段のスロット数（ABYSS だけ。無ければ 0。8 の段の右に並ぶ）
 */

/**
 * 広い配置の探査場の幅（023 §3）。1〜3 段目（コスト 2・4・6）の右に未確認帯域の列（カード 1 枚分）、
 * 4 段目はコスト 8 の段と（ABYSS は）コスト 10 の段を横に並べる。探査山札は 0.5 倍。さらに右に、4 段の高さ全部の除外場の列（幅 cV。024 §1.3）。
 *
 * @param {number} c cL
 * @param {ExploreSlots} rows
 * @returns {number}
 */
function wideExploreWidth(c, rows) {
    // 探査山札 + 山とスロットの間の gap 6px + スロット n 個（スロットどうしの gap は 0）
    const rowWidth = (/** @type {number} */ n) => (EXPLORE_PILE_WIDE + n) * c + SLOT_GAP;
    const upper = rowWidth(rows.top) + SIDE_GAP + c;
    const lower = rows.s10 > 0 ? rowWidth(rows.s8) + SIDE_GAP + rowWidth(rows.s10) : rowWidth(rows.s8);
    // 右端に除外場の専用の列（4 段の高さ全部。幅 cV = round(0.6c)。0 枚でも出す。024 §1）
    return Math.max(upper, lower) + SIDE_GAP + Math.round(VOID_COLUMN_RATIO * c) + MAT_CHROME;
}

/**
 * 画面幅・高さ・人数・探査場の 1 段の最大スロット数から、配置・プレイヤーの列の数・カード幅を決める（013 §3.2、022 §6-2 の案 B、023 §2・§3）。
 * 広い → 標準（1 行）→ 標準（5〜6 人だけ、ceil(P/2) 列の 2 段）→ 狭いの順に、条件を満たす最初の配置を使う。
 * 広い配置は、上の行に探査場（左。いつも 4 段）と自分の領域（右）、下の行にほかのプレイヤー。
 * cL は、探査場の 4 段が見えている高さに入る最大（下限 110、上限 220。幅に入らなければ幅まで）。
 * 列の数 cols は、広い・標準（1 行）が人数、狭いが 2（5〜6 人は 3 のこともある）。2〜4 人は 5A のまま変わらない。
 *
 * @param {number} width 盤面の内側の幅（px）
 * @param {number} height 見えている高さ（px）
 * @param {number} players 人数
 * @param {number} slots 探査場の 1 段の最大スロット数（標準・狭い配置の幅の計算用）
 * @param {boolean} hasOwn 自分の領域があるか（観戦者は無い）
 * @param {ExploreSlots} rows 探査場の段ごとのスロット数（広い配置の幅の計算用）
 * @returns {LayoutResult}
 */
function computeLayout(width, height, players, slots, hasOwn, rows) {
    const exploreWidth = (/** @type {number} */ c) => (1 + slots) * c + slots * SLOT_GAP + MAT_CHROME;
    const playerWidth = (/** @type {number} */ c) => 1.5 * c + PLAYER_EXTRA;
    const playersWidth = (/** @type {number} */ c, /** @type {number} */ k) => k * playerWidth(c) + (k - 1) * PLAYER_GAP;
    // 広い配置: 幅の上限 cW（探査場と自分が上の行に入る最大）。CARD_MIN_WIDE 未満なら広い配置にしない
    let cW = 0;
    for (let c = CARD_MAX_WIDE; c >= CARD_MIN_WIDE; c--) {
        const top = hasOwn ? wideExploreWidth(c, rows) + TABLE_GAP + playerWidth(c) : wideExploreWidth(c, rows);
        if (top <= width) {
            cW = c;
            break;
        }
    }
    if (cW >= CARD_MIN_WIDE) {
        // 高さの上限 cH: 探査場の 4 段が見えている高さに全部入る最大。低い画面は CARD_FLOOR_WIDE まで（足りない分はスクロール）
        const heightLimit = Math.floor((height - 3 * ROW_GAP - MAT_CHROME) / (4 * CARD_ASPECT));
        const c = Math.min(CARD_MAX_WIDE, cW, Math.max(CARD_FLOOR_WIDE, heightLimit));
        const others = players - (hasOwn ? 1 : 0);
        // ほかのプレイヤーを 1 行に並べられる最大の cS（自分のカード cL より大きくしない）。80 でも入らなければ 80（折り返す）
        let small = CARD_MIN_SMALL;
        for (let s = Math.min(CARD_MAX, c); s > CARD_MIN_SMALL; s--) {
            if (others <= 0 || playersWidth(s, others) <= width) {
                small = s;
                break;
            }
        }
        return { layout: 'wide', cardWidth: c, cols: players, smallWidth: small };
    }
    for (let c = CARD_MAX; c >= CARD_MIN_STANDARD; c--) {
        if (Math.max(exploreWidth(c), playersWidth(c, players)) <= width) {
            return { layout: 'standard', cardWidth: c, cols: players, smallWidth: c };
        }
    }
    // 5〜6 人: 1 行が入らなければ ceil(P/2) 列（3 列）の 2 段。3〜4 人は ceil(P/2) が 2 で、狭いと同じなので対象にしない
    const stackedCols = Math.ceil(players / 2);
    const stacked = stackedCols >= 3;
    if (stacked) {
        for (let c = CARD_MAX; c >= CARD_MIN_STANDARD; c--) {
            if (Math.max(exploreWidth(c), playersWidth(c, stackedCols)) <= width) {
                return { layout: 'standard', cardWidth: c, cols: stackedCols, smallWidth: c };
            }
        }
    }
    // 狭い。5〜6 人は 3 列と 2 列を比べ、カードが大きい方（同じなら行が減る 3 列）。6 人の 5 スロットの列は下限を 44 まで許す（U-04）
    const narrowMin = stacked && slots >= 5 ? CARD_MIN_NARROW_ROW5 : CARD_MIN_NARROW;
    const narrowCols = stacked ? [stackedCols, 2] : [Math.min(players, 2)];
    /** @type {LayoutResult | null} */
    let best = null;
    for (const k of narrowCols) {
        for (let c = CARD_MAX; c > narrowMin; c--) {
            if (Math.max(exploreWidth(c), playersWidth(c, k)) <= width) {
                if (best === null || c > best.cardWidth) {
                    best = { layout: 'narrow', cardWidth: c, cols: k, smallWidth: c };
                }
                break;
            }
        }
    }
    return best ?? { layout: 'narrow', cardWidth: narrowMin, cols: narrowCols[0], smallWidth: narrowMin };
}

/**
 * 2 つの配置の大小（正なら a が大きい）。配置の種類 → 列の数 → カード幅 → ほかのプレイヤーのカード幅の順。
 * 2〜4 人は、同じ配置の中で列の数が同じなので、カード幅の比較だけになる。
 *
 * @param {LayoutResult} a
 * @param {LayoutResult} b
 * @returns {number}
 */
function compareLayout(a, b) {
    if (a.layout !== b.layout) {
        return LAYOUT_RANK[a.layout] - LAYOUT_RANK[b.layout];
    }
    return a.layout === 'narrow'
        ? a.cardWidth - b.cardWidth || a.cols - b.cols
        : a.cols - b.cols || a.cardWidth - b.cardWidth || a.smallWidth - b.smallWidth;
}

/**
 * 名前の色が、星空の上のマット（023 §7）で読みにくい（コントラスト比 4.5 未満）かどうか。
 * 比べる地の輝度 0.015 は、マットを重ねた背景の明るい側の 99 % 点（中央値は 0.0055。星雲に重なる名前も読めるように、明るい側で見る）。
 *
 * @param {string} html getFormattedPlayerName の HTML
 * @returns {boolean}
 */
function isDimColor(html) {
    const m = /color:\s*#([0-9a-f]{6})/i.exec(html);
    if (m === null) {
        return false;
    }
    const channel = (/** @type {number} */ i) => {
        const v = parseInt(/** @type {string} */ (m[1]).slice(i, i + 2), 16) / 255;
        return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
    };
    const lum = 0.2126 * channel(0) + 0.7152 * channel(2) + 0.0722 * channel(4);
    return (lum + 0.05) / (0.015 + 0.05) < 4.5;
}

/**
 * 翻訳した文の ${key} を値に置き換える。
 *
 * @param {string} text
 * @param {Record<string, string | number>} values
 * @returns {string}
 */
function fmt(text, values) {
    return Object.entries(values).reduce((acc, [key, value]) => acc.replaceAll('${' + key + '}', String(value)), text);
}

/** 準備場の z の刻み。本体は order × STACK_STEP、付加カードはその上に 1 枚目が最前面（024 §6.3） */
const STACK_STEP = 10;

/**
 * 付加カード k 枚目（1 から）の z の足し分。1 枚目が最前面で、後ろの付加カードほど奥（2 枚目の絵を 1 枚目が覆う）。
 *
 * @param {number} k
 * @returns {number}
 */
function attachedStackOffset(k) {
    return Math.max(1, STACK_STEP / 2 - k);
}

/** 選択パネルの場所のまとまりの順（024 §7.2）。これ以外の zone は最後に、見出しなしで置く */
const PICK_ZONE_ORDER = ['prep', 'deck', 'acquired', 'facedown', 'dock', 'void'];

/**
 * 選択パネルの場所の見出し（024 §7.2。場所の名前と枚数）。知らない zone は空文字（見出しを出さない）。
 *
 * @param {string} zone
 * @param {number} count
 * @returns {string}
 */
function placeHeading(zone, count) {
    switch (zone) {
        case 'prep':
            return fmt(_('In your rig (${count})'), { count });
        case 'deck':
            return fmt(_('In your deck (${count})'), { count });
        case 'acquired':
            return fmt(_('Gained (${count})'), { count });
        case 'facedown':
            return fmt(_('Face down (${count})'), { count });
        case 'dock':
            return fmt(_('In your dock (${count})'), { count });
        case 'void':
            return fmt(_('In the void (${count})'), { count });
        default:
            return '';
    }
}

/**
 * 除外場のカード 1 枚（this.voidCards の要素）。必要な 4 つの値だけを数値にして持つ。
 *
 * @param {{ id: number | string, cardNo: number | string, art: number | string }} raw
 * @param {number | string} by 除外した人のプレイヤー ID（0 = なし）
 * @returns {{ id: number, cardNo: number, art: number, by: number }}
 */
function voidEntry(raw, by) {
    return { id: int(raw.id), cardNo: int(raw.cardNo), art: int(raw.art), by: int(by) };
}

/** 終了時のデッキ一覧のカード ID を、盤面のカードと重ならないようにするずらし幅 */
const FINAL_DECK_ID_OFFSET = 1000000;

/** AI のダイスが転がる時間（ms。ガイドライン D.3 の 0.5 秒前後） */
const AI_DICE_MS = 500;

/**
 * 席が AI か。AI は BGA のプレイヤーではない仮想のプレイヤーで、ID は負の数（サーバーの AiSeat::ID = -1。020 §5-2）。
 * ID の真偽判定や > 0 の比較で AI を落とさないよう、判定はこの関数を通す。
 *
 * @param {number | string} playerId
 * @returns {boolean}
 */
function isAiId(playerId) {
    return Number(playerId) < 0;
}

/**
 * AI のダイスの 1 回ぶん（N40 aiDiceRolled と gamedatas.ai.lastRoll を、画面で使う形にしたもの）。
 *
 * @typedef {object} AiRoll
 * @property {number} die 出目（1〜6）
 * @property {number} prepCount 振った時点の AI の準備枚数
 * @property {'draw' | 'stop'} choice
 */

// 拡大表示の寸法（014 §2.2。px）
const ZOOM_MAX_WIDTH = 360; // 画像の幅の上限
const ZOOM_MIN_IMAGE_WIDTH = 140; // 低い画面で下の欄が高いとき、画像を縮めてよい下限（それでも入らなければ下の欄をスクロールさせる）
const ZOOM_MIN_WIDTH = 200; // カードの横に出すとき、空きに合わせて縮めてよい下限の幅
const ZOOM_GAP = 8; // 画面の端・ホバーしたカードとの間隔
const ZOOM_CARD_RATIO = 559 / 400; // 拡大画像の高さ / 幅
/** 山札一覧の表示用 ID のずらし幅（盤面のカードと ID が重ならないように） */
const DRAW_PILE_ID_OFFSET = 2000000;
/** 除外場の積みの天辺・一覧の表示用 ID のずらし幅（盤面のカードと ID が重ならないように） */
const VOID_TOP_ID_OFFSET = 3000000;
const VOID_LIST_ID_OFFSET = 4000000;
/** 広い配置の除外場の専用の列（024 §1）の表示用 ID のずらし幅 */
const VOID_COLUMN_ID_OFFSET = 5000000;
/** 整備場の一覧の表示用 ID のずらし幅（盤面のカードと ID が重ならないように。除外場の列とは別の値にする） */
const DOCK_LIST_ID_OFFSET = 6000000;
/**
 * 全部の stock に同じ選択の見た目を渡す（bga-cards の addCard は、移動先の stock のスタイルのクラスを外す。
 * 渡さない stock があると、別の stock で付いた mj-selectable が、動いた先に残る）。
 */
const SELECTION_STYLES = {
    selectableCardStyle: { class: 'mj-selectable' },
    unselectableCardStyle: { class: 'mj-unselectable' },
    selectedCardStyle: { class: 'mj-selected' },
};
/** 整備場の畳み方（022 §4-5）: この枚数を超えたら、左から DOCK_FOLD_SHOWN 枚 + 「+N」の札にする */
const DOCK_FOLD_MAX = 6;
const DOCK_FOLD_SHOWN = 5;
/** 整備場のカードの向きが変わる時間（ms。ガイドライン D.3。CSS の .mj-dock の transition と同じ値） */
const DOCK_TURN_MS = 300;
/** お守りを裏返すクロスフェードの時間（ms。022 §7-5）と、持ち主が変わらないときの強調の時間 */
const AMULET_FADE_MS = 300;
const AMULET_PULSE_MS = 500;
/**
 * 探査列のスロット 0 が画面のどちらの端か（019 §9.2・U-16）。'far' = 探査山札から遠い端（山札が左なら右端。改訂版）、'near' = 探査山札に近い端（初版）。
 * 切り替えは #mj-board の data-mj-row0 と CSS（.mj-row-slots の向き）で効く。
 */
const ROW_SLOT0_EDGE = 'far';

export class Game {
    /**
     * @param {Bga} bga
     */
    constructor(bga) {
        this.bga = bga;
        /** @type {any} */
        this.gamedatas = null;

        /** @type {Record<number, PlayerArea>} */
        this.areas = {};
        /** @type {Record<number, MjStats>} */
        this.stats = {};
        /** 準備の選択を終えたプレイヤー（内容は持たない。009 §9.1） */
        this.chosen = new Set();
        /** @type {number[]} */
        this.exploreOrder = [];
        this.exploreIndex = -1;
        /** 準備フェイズが終わっている間は「準備終了」の印を出さない */
        this.prepOver = false;
        this.gameEnded = false;
        /** setup() の間だけ true。初期配置のカードはアニメーションなしで置く（走ったままの animation に、続く通知の移動が重なるのを防ぐ） */
        this.inSetup = false;
        /** withoutAnimation() の中だけ 0 より大きい。表示専用のカードを動きなしで置くための旗（入れ子に対応して数える） */
        this.noAnimationDepth = 0;
        /** @type {Record<number, { holder: number, strong: boolean }>} お守り（カード ID → 保持者と強弱。022 §7。1 枚の卓は弱 1 枚だけ） */
        this.amulets = {};
        /** 強弱の名札を出すか（お守りが 2 枚の卓だけ。022 §7-1） */
        this.amuletTags = false;
        /** @type {any[]} 探査場・全員の領域のすべての stock（ID から場所を探すのに使う） */
        this.allStocks = [];
        /** @type {Record<number, any>} 探査山札（コスト別の Deck） */
        this.exploreDecks = {};
        /** @type {Record<number, any>} 探査場の列（コスト別の SlotStock） */
        this.rowStocks = {};
        /** @type {Record<number, number>} 列の規定枚数（コスト別。011 で超えたぶんのスロットはカードが無くなったら畳む） */
        this.rowQuota = {};
        /** @type {any} */
        this.unknownStock = null;
        /** @type {Map<number, { power: number, fame: number }>} 準備場のカードの現在の探査力・名声（rigCards。効果の適用後。数字のチップに出す） */
        this.rigValues = new Map();
        /** @type {Map<number, number[]>} プレイヤー ID => rigValues に控えたカード ID */
        this.rigIdsByPlayer = new Map();
        /** @type {{ id: number, cardNo: number, art: number, by: number }[]} 除外場のカード（除外した順） */
        this.voidCards = [];
        /** @type {HTMLElement | null} */
        this.voidModal = null;
        /** @type {any} 除外場の積みの天辺の stock（描き直すたびに作り直す） */
        this.voidTopStock = null;
        /** @type {any} 広い配置の除外場の専用の列の stock（描き直すたびに作り直す。024 §1） */
        this.voidColumnStock = null;
        /** 一覧の窓（除外場・整備場・山札）と終了時のデッキ一覧の stock。描き直すときに前のものを外す */
        /** @type {any[]} */
        this.voidListStocks = [];
        /** @type {any[]} */
        this.dockListStocks = [];
        /** @type {any[]} */
        this.pileListStocks = [];
        /** @type {any[]} */
        this.finalDeckStocks = [];
        /** 広い配置の除外場の列を最後に描いたときの、列に入る枚数 N（列・見出しの大きさが変わって N が変わったら描き直す） */
        this.voidCapacity = 0;
        /** @type {Record<number, { id: number, cardNo: number, art: number, sideways: boolean, order: number }[]>} プレイヤー ID => 整備場のカード（整備した順 = 左から。畳んでいても全部を持つ。これが画面の真実） */
        this.dockEntries = {};
        /** @type {Set<number>} 探査開始時・探査中の効果を止められた人（A135・A152。getAllDatas の exploreSuppressed と通知 exploreStartEffect。ラウンドの始めに空にする） */
        this.exploreSuppressed = new Set();
        /** @type {EffectChoice | null} 状態 27 の画面（通知 effectRequest・effectPending の届け先） */
        this.effectChoice = null;
        /** 整備場を畳まずに全部並べる（022 §4-5。整備場から選ぶ状態の間だけ true にできる。setDockExpanded） */
        this.dockExpanded = false;
        /** @type {HTMLElement | null} 整備場の一覧（山札・除外場の一覧と同じ部品。ABYSS を使う卓だけ） */
        this.dockModal = null;
        /** @type {number | null} 整備場の一覧を開いているプレイヤー */
        this.dockModalPlayer = null;
        /** @type {any} */
        this.cardsManager = null;
        /** @type {Record<number, number>} */
        this.pileCounts = {};
        /** @type {Record<string, boolean>} 拡大用シートの読み込み済みフラグ */
        this.zoomReady = {};
        /** @type {Record<number, any>} カード番号 => ツールチップ用の内容（サーバーの CardInfoView） */
        this.cardInfo = {};
        /** @type {Map<string, Record<string, { f: number, clipped: boolean, lines?: number }>>} 文字の層が枠に収まる縮め方の測定結果（019 §4.2・§4.5。設計寸法で測るので表示の幅に依らない） */
        this.faceFit = new Map();
        /** @type {Map<string, number>} 盤面用の面の名前の縮め方（BOARD_FACE.nameSteps の値。名前・言語・書体の状態ごと） */
        this.boardNameFits = new Map();
        /** @type {HTMLElement | null} 収まりを測る画面外の入れ物 */
        this.faceStageEl = null;
        this.lastPointerType = 'mouse';
        /** @type {HTMLElement | null} 拡大中のカード（選べるカードなら、拡大をタップして選べる） */
        this.zoomCard = null;
        /** @type {ReturnType<typeof setTimeout> | null} */
        this.zoomTimer = null;
        this.zoomOpen = false;
        /** @type {'mouse' | 'touch'} 開いている拡大表示の種類（開くときの pointerType で決める） */
        this.zoomPointer = 'mouse';
        /** 長押しで開いた指が、まだ離れていない */
        this.zoomHeld = false;
        /** 長押しの指を離した直後の click を 1 回消費する */
        this.zoomSwallowClick = false;
        /** @type {{ id: number, cardNo: number, art: number }[] | null} 自分の山札の一覧（オプション 102。カード番号順。無効・観戦者は null） */
        this.myDrawPile = null;
        /** @type {HTMLElement | null} */
        this.drawPileModal = null;
        /** @type {any} 解決の選択でカードを見せる一時的な置き場（LineStock） */
        this.choiceStock = null;
        /** @type {Element[]} 強調表示中のカード要素 */
        this.highlighted = [];
        /** @type {number | null} 007 が保持した列のカード */
        this.lockedCardId = null;
        this.playerCount = 0;
        /** @type {AiRoll | null} AI の直前のダイスの出目（次に振るまで残す。020 §6-6） */
        this.aiRoll = null;
        /** @type {{ aiFame: number, bothLost: boolean } | null} ゲーム終了後の AI との勝敗（N42・gamedatas.aiOutcome） */
        this.aiOutcome = null;
        this.layoutKey = '';
        /** 最終ラウンドのバナーを出し済みか */
        this.lastTurnBannerShown = false;

        this.bga.states.register('ExploreAiTurn', new ExploreAiTurn(this, bga));
        this.bga.states.register('PrepChoice', new PrepChoice(this, bga));
        this.bga.states.register('PrepChoiceLate', new PrepChoiceLate(this, bga));
        this.bga.states.register('PrepChoiceLateMulti', new PrepChoiceLate(this, bga, true));
        this.bga.states.register('PrepSwitchChoice', new StopSwitchChoice(this, bga));
        this.bga.states.register('DrawSwitchChoice', new StopSwitchChoice(this, bga));
        this.bga.states.register('ExploreChoose', new ExploreChoose(this, bga));
        this.bga.states.register('ReturnPodDecision', new ReturnPodDecision(this, bga));
        this.bga.states.register('CopySourceChoice', new RowCardChoice(this, bga, {
            title: _('${you} may choose a card to copy'),
            others: _('${actplayer} may choose a card to copy'),
            button: _('Copy the selected card'),
            action: 'actChooseCopySource',
            skip: { label: _('Do not copy'), action: 'actSkipCopy' },
        }));
        this.bga.states.register('WormholeChoice', new WormholeChoice(this, bga));
        this.bga.states.register('LaserSightChoice', new RowCardChoice(this, bga, {
            title: _('${you} must choose a card to lock'),
            others: _('${actplayer} must choose a card to lock'),
            button: _('Lock the selected card'),
            action: 'actChooseLockedCard',
        }));
        this.bga.states.register('SimultaneousEffects', new SimultaneousEffects(this, bga));
        this.bga.states.register('ExploreOnExploreChoice', new ExploreOnExploreChoice(this, bga));
        this.bga.states.register('AcquireExcludeChoice', new PrepExcludeChoice(this, bga, {
            title: _('${you} must banish a card from your rig'),
            others: _('${actplayer} must banish a card from their rig'),
            button: _('Banish the selected card'),
            skip: null,
        }));
        this.bga.states.register('FreeAcquireChoice', new FreeAcquireChoice(this, bga));
        this.bga.states.register('DeckExcludeChoice', new DeckExcludeChoice(this, bga));
        this.effectChoice = new EffectChoice(this, bga);
        this.bga.states.register('EffectChoice', this.effectChoice);
        this.bga.states.register('AmuletExcludeChoice', new PrepExcludeChoice(this, bga, {
            title: _('${you} may banish a card from your rig'),
            others: _('${actplayer} may banish a card from their rig'),
            button: _('Banish the selected card'),
            skip: _('Do not banish'),
        }));
    }

    /**
     * ページの表示・再読み込みのたびに呼ばれる。gamedatas は PHP の getAllDatas の戻り値（007 §8.2）。
     * I-05 以降が足す項目（prep、acquired、prepCount、options など）が無くても動くようにしてある。
     *
     * @param {any} gamedatas
     */
    setup(gamedatas) {
        this.inSetup = true;
        this.gamedatas = gamedatas;
        this.cardInfo = gamedatas.cardInfo ?? {};
        abyssEnabled = gamedatas.options?.abyss === true;
        COSTS = exploreCostsOf(gamedatas);
        // 拡大用のシートは使うまで読み込まない（009 §3.3）。ABYSS のシートは `img/abyss/` にあって BGA が先読みしないので、dontPreload は要らない
        this.bga.images.dontPreloadImages(activeZoomSheets('standard').map((s) => s.file));
        if (abyssEnabled) {
            // ABYSS を使う卓だけ、盤面用の面のシートを先に読む（サブフォルダの画像は preloadImages で。公式の「Images」の使い方）。zoom は起動後のアイドル時間（下の preload）
            // この関数がない環境では何もしない（面の画像は、カードの要素ができたときにブラウザが読む。先読みがないだけ）
            const images = /** @type {any} */ (this.bga.images);
            if (typeof images.preloadImages === 'function') {
                images.preloadImages(BOARD_FACE.sheets.art.concat(BOARD_FACE.sheets.panel).filter((x) => x.set === 'abyss').map((x) => x.file));
            }
        }
        // カード面の書体（src/fonts/）を先に読み込む。読み込みが終わったら、収まりの測定結果を捨てて測り直す（019 §4.4）
        const fonts = document.fonts;
        if (fonts !== undefined) {
            Promise.all(FACE_FONT_CHECKS.map((font) => fonts.load(font)))
                .catch(() => {})
                .then(() => fonts.ready)
                .then(() => {
                    this.faceFit.clear();
                    this.boardNameFits.clear();
                    this.refreshBoardFaceNames();
                }, () => {});
        }

        const animationManager = new BgaAnimations.Manager({
            animationsActive: () => !this.inSetup && this.noAnimationDepth === 0 && this.bga.gameui.bgaAnimationsActive(),
        });
        this.cardsManager = new BgaCards.Manager({
            animationManager,
            type: 'mj-card',
            getId: (/** @type {MjCard} */ card) => card.id,
            // 表面を常に使い、山札の天辺だけ偽のカード（cardNo 0）で裏面を出す（009 §10）
            isCardVisible: (/** @type {MjCard} */ card) => card.cardNo > 0,
            // bga-cards 1.x は戻り値を 90° 単位の回数として扱う（1 = 90°）
            getCardRotation: (/** @type {MjCard} */ card) => (card.sideways === true ? 1 : 0),
            fakeCardGenerator: (/** @type {string} */ deckId) => ({ id: `${deckId}-top`, cardNo: 0, art: 0 }),
            ...SELECTION_STYLES,
            cardWidth: 120,
            cardHeight: Math.round(120 * CARD_ASPECT),
            cardBorderRadius: '4%',
            setupDiv: (/** @type {MjCard} */ card, /** @type {HTMLDivElement} */ div) => this.setupCardDiv(card, div),
            setupFrontDiv: (/** @type {MjCard} */ card, /** @type {HTMLDivElement} */ div) => this.setupBoardFace(card, div),
            setupBackDiv: (/** @type {MjCard} */ _card, /** @type {HTMLDivElement} */ div) => this.setupBoardBack(div),
        });

        const playerOrder = /** @type {number[]} */ (gamedatas.playerOrder.map(int));
        const isSpectator = this.bga.players.isCurrentPlayerSpectator();
        const me = int(this.bga.players.getCurrentPlayerId());
        this.prepOver = gamedatas.phase !== 'prep';
        this.gameEnded = gamedatas.phase === 'end' || (typeof g_archive_mode !== 'undefined' && g_archive_mode);
        this.playerCount = playerOrder.length;
        // 探査フェイズ中の再読み込みで、手番の表示と強調を復元する（ガイドライン F.2）
        this.exploreOrder = (gamedatas.exploreOrder ?? []).map(int);
        this.exploreSuppressed = new Set((gamedatas.exploreSuppressed ?? []).map((/** @type {{ player: number }} */ e) => int(e.player)));
        this.exploreIndex = int(gamedatas.exploreIndex ?? -1);

        // 領域の並び: 自分を先頭に、席順で続ける。観戦者は席順のまま全員を縮小表示（009 §7.2・§11）。
        // AI（2 人用）は人の回転に入れず、いつも最後（自分 → もう 1 人の人 → AI。020 §6-6）
        const humanOrder = playerOrder.filter((id) => !isAiId(id));
        const myIndex = humanOrder.indexOf(me);
        const ordered = isSpectator || myIndex < 0
            ? playerOrder
            : [...humanOrder.slice(myIndex), ...humanOrder.slice(0, myIndex), ...playerOrder.filter(isAiId)];
        // 直前のダイスの出目と、終了後の勝敗を復元する（再読み込み・リプレイ。020 §6-7）
        this.aiRoll = this.toAiRoll(gamedatas.ai?.lastRoll);
        if (gamedatas.aiOutcome !== undefined && gamedatas.aiOutcome !== null) {
            this.aiOutcome = { aiFame: int(gamedatas.aiOutcome.ai_fame), bothLost: gamedatas.aiOutcome.both_lost === true };
        }

        this.bga.gameArea.getElement().insertAdjacentHTML('beforeend', `
            <div id="mj-board" class="mj-board" data-mj-layout="narrow">
                <div id="mj-choice" class="mj-choice mj-mat mj-scope" hidden>
                    <span class="mj-label"></span>
                    <div id="mj-choice-cards" class="mj-choice-cards"></div>
                </div>
                <div id="mj-table" class="mj-table">
                    <div id="mj-explore" class="mj-explore mj-mat mj-scope" role="group" aria-label="${_('Explore space')}"></div>
                    <div id="mj-players" class="mj-players"></div>
                </div>
                <div id="mj-final" class="mj-final"></div>
            </div>
            <div id="mj-zoom" class="mj-zoom" hidden aria-hidden="true" role="dialog">
                <div id="mj-zoom-img" class="mj-zoom-img"></div>
                <div id="mj-zoom-text" class="mj-zoom-text"></div>
            </div>
        `);
        // 拡大表示は body 直下へ移す。ゲーム領域の祖先に transform や zoom があると、position: fixed の基準がずれて端が切れる
        document.body.appendChild(/** @type {HTMLElement} */ (document.getElementById('mj-zoom')));

        document.getElementById('mj-board')?.setAttribute('data-mj-row0', ROW_SLOT0_EDGE);
        for (const [pid, data] of Object.entries(gamedatas.players ?? {})) {
            this.storeRigCards(int(pid), /** @type {any} */ (data)?.rigCards);
        }
        this.setupExplore(gamedatas, playerOrder.length);
        this.setupLayout();
        for (const playerId of ordered) {
            if (isAiId(playerId)) {
                this.addAiPanel(playerId, gamedatas.players[playerId] ?? {});
            }
            this.setupPlayerArea(playerId, gamedatas.players[playerId] ?? {});
        }
        this.setupAmulets(gamedatas.charm, gamedatas.charmStrong);
        for (const [pid, cards] of Object.entries(gamedatas.finalDecks ?? {})) {
            this.showFinalDeck(int(pid), /** @type {any[]} */ (cards), toTieSummary(gamedatas.finalSummaries?.[pid]));
        }
        if (gamedatas.lockedCard !== null && gamedatas.lockedCard !== undefined) {
            this.lockedCardId = int(gamedatas.lockedCard.cardId);
            this.markLocked(this.lockedCardId, true);
        }
        this.chosen = new Set((gamedatas.gamestate?.args?.chosen ?? []).map(int));
        this.refreshAllStats();
        for (const playerId of ordered) {
            this.refreshFaceNumbers(playerId);
        }
        this.renderAiDice(false);
        this.renderAiOutcome();
        if (Array.isArray(gamedatas.myDrawPile) && !isSpectator) {
            this.myDrawPile = gamedatas.myDrawPile;
            this.setupDrawPileViewer(me);
        }
        this.setupDockModal();
        this.setupZoom();
        this.setupNotifications();
        this.showLastTurnBannerOnLoad();
        this.inSetup = false;
    }

    /**
     * 配置（広い・標準・狭い）とカード幅を決める（013 §3）。ゲーム領域の幅と、見えている高さが変わったら再計算する。
     * カード幅 cL は <html> の CSS 変数 --mj-cw に入れる（移動中のカードは盤面の外へ出るため。minimumjourney.css の :root が --mj-w に使う）。
     * ほかのプレイヤーの領域と終了後の一覧のカード幅 cS は --mj-cs（広い配置だけ cL と違う。023 §1）。
     */
    setupLayout() {
        // 変更は requestAnimationFrame で 1 回にまとめる（RO のコールバック内で同期的に大きさを変えると
        // 「ResizeObserver loop completed with undelivered notifications」になる）
        let queued = false;
        const update = () => {
            if (queued) {
                return;
            }
            queued = true;
            requestAnimationFrame(() => {
                queued = false;
                this.updateLayout();
            });
        };
        window.addEventListener('resize', update);
        if (typeof ResizeObserver !== 'undefined') {
            new ResizeObserver(update).observe(this.bga.gameArea.getElement());
        }
        this.updateLayout();
    }

    /** 配置とカード幅を再計算する。探査場の 1 段の最大スロット数（011 で増減する）が変わったときも呼ぶ */
    updateLayout() {
        const area = this.bga.gameArea.getElement();
        const board = document.getElementById('mj-board');
        if (board === null || area.clientWidth <= 0) {
            return;
        }
        const rawWidth = Math.min(area.clientWidth, BOARD_MAX) - 2 * BOARD_PAD;
        // ページ上端からゲーム領域までの高さ（トップバー・ステータスバーなど）と、盤面の上の padding を引いた、見えている高さ
        const height = window.innerHeight - (area.getBoundingClientRect().top + window.scrollY) - BOARD_PAD;
        const slots = Math.max(1, ...COSTS.map((cost) => this.rowStocks[cost]?.getSlotsIds().length ?? this.rowQuota[cost] ?? 0));
        const hasOwn = !this.bga.players.isCurrentPlayerSpectator();
        const slotsOf = (/** @type {number} */ cost) => this.rowStocks[cost]?.getSlotsIds().length ?? this.rowQuota[cost] ?? 0;
        /** @type {ExploreSlots} */
        const rows = { top: Math.max(1, slotsOf(2), slotsOf(4), slotsOf(6)), s8: slotsOf(8), s10: COSTS.includes(10) ? slotsOf(10) : 0 };
        let next = computeLayout(rawWidth, height, this.playerCount, slots, hasOwn, rows);
        // ヒステリシス: 大きい配置・大きいカード幅（cL・cS のどちらも）へ変えるのは、幅が 24px 狭くても同じ結果になるときだけ。小さい方へはすぐ変える
        const [curLayout, curWidth, curCols, curSmall] = this.layoutKey.split('-');
        const current = this.layoutKey === '' ? null : { layout: /** @type {'wide' | 'standard' | 'narrow'} */ (curLayout), cardWidth: Number(curWidth), cols: Number(curCols), smallWidth: Number(curSmall) };
        if (current !== null && compareLayout(next, current) > 0) {
            const safe = computeLayout(rawWidth - LAYOUT_HYSTERESIS, height, this.playerCount, slots, hasOwn, rows);
            if (compareLayout(safe, next) !== 0) {
                // 現在の配置が今の幅でも収まるかを確かめる（収まらなければ、安全な方へ）
                next = compareLayout(safe, current) < 0 ? safe : current;
            }
        }
        const { layout, cardWidth, cols, smallWidth } = next;
        const key = `${layout}-${cardWidth}-${cols}-${smallWidth}`;
        if (key === this.layoutKey) {
            return;
        }
        this.layoutKey = key;
        board.dataset.mjLayout = layout;
        // 列の数が人数より少ない標準の配置（5〜6 人の 2 段）は grid にする。狭い配置は常に grid（列の数は --mj-player-cols）
        board.toggleAttribute('data-mj-stacked', layout === 'standard' && cols < this.playerCount);
        board.style.setProperty('--mj-player-cols', String(cols));
        document.documentElement.style.setProperty('--mj-cw', `${cardWidth}px`);
        document.documentElement.style.setProperty('--mj-cs', `${smallWidth}px`);
        // 広い配置の除外場の列のカード幅と、整備場のカード幅（自分・ほかの人。024 §1.2・§3.2。CSS に round() を持ち込まず、ここで整数にする）
        document.documentElement.style.setProperty('--mj-cv', `${Math.round(VOID_COLUMN_RATIO * cardWidth)}px`);
        document.documentElement.style.setProperty('--mj-dock-w', `${Math.max(DOCK_WIDE_MIN, Math.round(VOID_COLUMN_RATIO * cardWidth))}px`);
        document.documentElement.style.setProperty('--mj-dock-ws', `${Math.max(DOCK_WIDE_MIN, Math.round(VOID_COLUMN_RATIO * smallWidth))}px`);
        // 除外場の列は広い配置だけ（配置か cL が変わると、列のカード幅・畳みの枚数が変わるので描き直す）
        this.renderVoid();
    }

    /**
     * 名前の文字列（タグなし）。
     *
     * @param {number} playerId
     * @returns {string}
     */
    plainName(playerId) {
        const holder = document.createElement('div');
        holder.innerHTML = this.playerNameHtml(playerId);
        return holder.textContent ?? '';
    }

    /**
     * 色付きの名前の HTML。AI（BGA のプレイヤーではない）は、getFormattedPlayerName が使えるか分からないので、
     * gamedatas.players の名前と色から自分で作る。人は BGA の関数のまま。
     *
     * @param {number} playerId
     * @returns {string}
     */
    playerNameHtml(playerId) {
        if (!isAiId(playerId)) {
            return this.bga.players.getFormattedPlayerName(playerId);
        }
        const ai = this.gamedatas?.players?.[playerId];
        const color = typeof ai?.color === 'string' && /^[0-9a-f]{6}$/i.test(ai.color) ? ` color:#${ai.color};` : '';
        return `<span class="mj-ai-name" style="font-weight:bold;${color}">${escapeHtml(String(ai?.name ?? 'AI'))}</span>`;
    }

    /** アニメーションを出してよいか（setup の間と、プレイヤーがアニメーションを切っているときは出さない） */
    animationsOn() {
        return !this.inSetup && this.bga.gameui.bgaAnimationsActive();
    }

    /**
     * fn を実行する間だけ、カードの動き（fadeIn・slideIn・slideAndAttach）を切る。fn は同期で、中で addCard / addCards / removeAll を呼ぶ。
     * 描き直すだけの表示専用のカード（除外場の列・一覧の窓・選択パネルなど）はこれで置く。
     * bga-cards の addCard は、要素がまだ document に無いと既定で fadeIn する。動いている間（約 500 ms）、要素は置き場ではなく
     * body の下の animation surface にあり、その間に描き直しが重なると要素が消せず、次の addCard が失敗して列が壊れる。
     * 動きは呼ばれた時点で同期に animationsActive() を見るので、同期の間だけ旗を立てれば足りる。
     *
     * @template T
     * @param {() => T} fn
     * @returns {T}
     */
    withoutAnimation(fn) {
        this.noAnimationDepth++;
        try {
            return fn();
        } finally {
            this.noAnimationDepth--;
        }
    }

    /**
     * 一覧の窓の stock を外す（描き直す前に呼ぶ）。
     *
     * @param {any[]} stocks
     */
    clearListStocks(stocks) {
        for (const stock of stocks.splice(0)) {
            this.cardsManager.removeStock(stock);
        }
    }

    /**
     * 一覧の窓の置き場に、表示専用のカードを動きなしで置く。作った stock は stocks に控える（次の描き直しで clearListStocks が外す）。
     *
     * @param {any[]} stocks
     * @param {HTMLElement} holder
     * @param {object} settings
     * @param {MjCard[]} cards
     */
    addListCards(stocks, holder, settings, cards) {
        const stock = new BgaCards.LineStock(this.cardsManager, holder, settings);
        stocks.push(stock);
        this.withoutAnimation(() => stock.addCards(cards));
    }

    /**
     * 最終ラウンドのバナー（BGA 標準）。reason は通知 gameEndTriggered の reason（unknown / pile8。
     * コスト 10 を使う卓は最も遠い山のコスト 10 が尽きたときの値で、名前は 021 §13-4 の確定待ち。想定は pile10。
     * unknown と pile8 以外は、最も遠い探査山札が尽きた理由として出す。022 §13 R-15）。
     *
     * @param {string} reason
     */
    showLastTurnBanner(reason) {
        if (this.lastTurnBannerShown) {
            return;
        }
        this.lastTurnBannerShown = true;
        let message;
        if (reason === 'unknown') {
            message = _('This is the last round: Unknown has been gained');
        } else if (reason === 'pile8' || farthestCost() === 8) {
            message = _('This is the last round: the Cost 8 supply pile is empty');
        } else {
            message = fmt(_('This is the last round: the Cost ${cost} supply pile is empty'), { cost: farthestCost() });
        }
        this.bga.gameArea.addLastTurnBanner(message);
    }

    /** ページ読み込み時、ゲーム終了前で最も遠い探査山札（コスト 8、コスト 10 を使う卓は 10）が尽きている／未確認帯域が場にないなら、バナーを出す */
    showLastTurnBannerOnLoad() {
        if (this.gameEnded) {
            return;
        }
        const farthest = farthestCost();
        if (this.pileCounts[farthest] === 0) {
            this.showLastTurnBanner(`pile${farthest}`);
        } else if (this.gamedatas.unknown === null || this.gamedatas.unknown === undefined) {
            this.showLastTurnBanner('unknown');
        }
    }

    /**
     * 要素にアクセシブルな名前（と、必要ならツールチップ）を付ける。ツールチップは id のある要素だけ（addTooltip の制約）。
     *
     * @param {HTMLElement | null} element
     * @param {string} text
     * @param {boolean} [tooltip]
     */
    describe(element, text, tooltip = true) {
        if (element === null) {
            return;
        }
        if (element.tagName !== 'BUTTON') {
            element.setAttribute('role', 'group');
        }
        element.setAttribute('aria-label', text);
        if (tooltip && element.id !== '') {
            this.bga.gameui.addTooltip(element.id, text, '');
        }
    }

    // ---- 探査場 -----------------------------------------------------------

    /**
     * @param {any} gamedatas
     * @param {number} playerCount
     */
    setupExplore(gamedatas, playerCount) {
        const quota = gamedatas.rowQuota ?? defaultRowQuota(playerCount);
        this.rowQuota = Object.fromEntries(COSTS.map((cost) => [cost, int(quota[cost] ?? 0)]));
        const root = /** @type {HTMLElement} */ (document.getElementById('mj-explore'));
        const rowHtml = (/** @type {number} */ cost) => `
            <div class="mj-row" data-cost="${cost}">
                <div class="mj-pile-wrap">
                    <div id="mj-explore-deck-${cost}" class="mj-pile mj-explore-deck"></div>
                    <span class="mj-cost-token" aria-hidden="true">${cost}</span>
                </div>
                <div id="mj-row-${cost}" class="mj-row-slots"></div>
            </div>`;
        // コスト 8 以上の段は 1 つの組に包む。標準・狭いでは箱を作らず（display: contents）今の縦並び、広い配置では横に並べて 4 段目にする（023 §2）
        const rowsHtml = COSTS.filter((cost) => cost < 8).map(rowHtml).join('')
            + `<div class="mj-row-last">${COSTS.filter((cost) => cost >= 8).map(rowHtml).join('')}</div>`;
        root.innerHTML = `
            <div class="mj-top-row">
                <div class="mj-unknown-wrap">
                    <div id="mj-unknown" class="mj-unknown"></div>
                </div>
                <div id="mj-void-wrap" class="mj-void-wrap" hidden>
                    <div id="mj-void-top" class="mj-void-top"></div>
                    <div id="mj-void-column" class="mj-void-column"></div>
                    <button type="button" id="mj-void-open" class="mj-void-open"><span class="mj-void-title">${_('The void')}</span> <span id="mj-void-count" class="mj-count mj-void-count"></span></button>
                </div>
            </div>
            ${rowsHtml}`;
        // 使う Unknown のカード（Unknown は 10、II は 12、III は 13）のコスト。場に無いときは標準の 10
        const unknownCost = int(this.cardInfo[gamedatas.unknown?.cardNo]?.cost ?? 10);
        this.describe(document.getElementById('mj-unknown'), fmt(_('Unknown: Cost ${cost}'), { cost: unknownCost }), false);

        this.unknownStock = this.registerStock(new BgaCards.LineStock(this.cardsManager, document.getElementById('mj-unknown'), { gap: '0', ...SELECTION_STYLES }));
        if (gamedatas.unknown) {
            this.unknownStock.addCard(this.toCard(gamedatas.unknown));
        }

        for (const cost of COSTS) {
            this.pileCounts[cost] = int(gamedatas.piles?.[cost] ?? 0);
            const deckEl = /** @type {HTMLElement} */ (document.getElementById(`mj-explore-deck-${cost}`));
            this.exploreDecks[cost] = this.registerStock(new BgaCards.Deck(this.cardsManager, deckEl, {
                cardNumber: this.pileCounts[cost],
                counter: { show: true, position: 'bottom', extraClasses: 'mj-count' },
                ...SELECTION_STYLES,
            }));
            const slotCount = Math.max(int(quota[cost] ?? 0), ...(gamedatas.rows?.[cost] ?? []).map((/** @type {{ slot: number }} */ r) => int(r.slot) + 1));
            this.rowStocks[cost] = this.registerStock(new BgaCards.SlotStock(this.cardsManager, document.getElementById(`mj-row-${cost}`), {
                slotsIds: Array.from({ length: slotCount }, (_v, i) => i),
                slotClasses: ['mj-slot'],
                mapCardToSlot: (/** @type {MjCard} */ card) => card.slot ?? 0,
                gap: '0',
                ...SELECTION_STYLES,
            }));
            for (const entry of gamedatas.rows?.[cost] ?? []) {
                this.rowStocks[cost].addCard(this.toCard(entry.card, { slot: int(entry.slot) }));
            }
        }
        this.updatePileMarks();
        this.voidCards = (gamedatas.void ?? []).map((/** @type {{ id: number, cardNo: number, art: number, by?: number }} */ c) => voidEntry(c, c.by ?? 0));
        this.setupVoid();
    }

    // ---- 除外場（019 §9.3） --------------------------------------------------

    /** 除外場の一覧（山札の一覧と同じ部品）を作り、開閉の操作をつなぐ。1 枚以上あるときだけ画面に出る */
    setupVoid() {
        document.body.insertAdjacentHTML('beforeend', `
            <div id="mj-void-modal" class="mj-pile-modal" hidden>
                <div class="mj-pile-dialog mj-scope" role="dialog" aria-modal="true" aria-label="${_('The void')}">
                    <div class="mj-pile-dialog-head">
                        <span class="mj-label">${_('The void')} <span id="mj-void-modal-count"></span></span>
                        <button type="button" id="mj-void-close" class="mj-pile-close" aria-label="${_('Close')}">×</button>
                    </div>
                    <p class="mj-pile-note">${_('Cards banished, in the order they were banished.')}</p>
                    <div id="mj-void-modal-cards" class="mj-void-list"></div>
                </div>
            </div>`);
        const modal = /** @type {HTMLElement} */ (document.getElementById('mj-void-modal'));
        this.voidModal = modal;
        document.getElementById('mj-void-open')?.addEventListener('click', () => this.toggleVoid(true));
        document.getElementById('mj-void-close')?.addEventListener('click', () => this.toggleVoid(false));
        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                this.toggleVoid(false);
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !modal.hidden) {
                this.toggleVoid(false);
            }
        });
        this.renderVoid();
        // 列の高さ・見出しの高さ（書体の読み込み・文字の折り返しで変わる）が変わって、入る枚数 N が変わったら描き直す（広い配置だけ）
        const wrap = document.getElementById('mj-void-wrap');
        const open = document.getElementById('mj-void-open');
        if (wrap !== null && open !== null && typeof ResizeObserver !== 'undefined') {
            const observer = new ResizeObserver(() => {
                if (document.getElementById('mj-board')?.dataset.mjLayout === 'wide' && this.voidColumnCapacity(wrap) !== this.voidCapacity) {
                    this.renderVoid();
                }
            });
            observer.observe(wrap);
            observer.observe(open);
        }
    }

    /** @param {boolean} open */
    toggleVoid(open) {
        if (this.voidModal === null) {
            return;
        }
        this.voidModal.hidden = !open;
        if (open) {
            this.hideZoom();
            this.renderVoid();
        }
    }

    /**
     * 除外場の積み（標準・狭い配置はいちばん上のカード 1 枚。広い配置は専用の列）・枚数と、開いていれば一覧を、this.voidCards に合わせて描き直す。
     * 配置が変わったとき・cL が変わったときも updateLayout が呼ぶ。
     */
    renderVoid() {
        const wrap = document.getElementById('mj-void-wrap');
        const top = document.getElementById('mj-void-top');
        const column = document.getElementById('mj-void-column');
        if (wrap === null || top === null || column === null) {
            return;
        }
        const cards = this.voidCards;
        const wide = document.getElementById('mj-board')?.dataset.mjLayout === 'wide';
        // 標準・狭い配置は 0 枚の枠を出さない（013 §5.2）。広い配置は 0 枚でも列（空の破線の枠）を出す（024 §1.2）
        wrap.hidden = !wide && cards.length === 0;
        top.replaceChildren();
        column.replaceChildren();
        // 同じ要素に stock を重ねて登録しない（積みを描き直すたびに、前の stock を外す）
        if (this.voidTopStock !== null) {
            this.cardsManager.removeStock(this.voidTopStock);
            this.voidTopStock = null;
        }
        if (this.voidColumnStock !== null) {
            this.cardsManager.removeStock(this.voidColumnStock);
            this.voidColumnStock = null;
        }
        const count = document.getElementById('mj-void-count');
        if (count !== null) {
            count.textContent = String(cards.length);
        }
        const button = document.getElementById('mj-void-open');
        button?.setAttribute('aria-label', `${_('The void')} (${cards.length})`);
        const last = cards[cards.length - 1];
        if (wide) {
            this.renderVoidColumn(wrap, column);
        } else if (last !== undefined) {
            const topStock = new BgaCards.LineStock(this.cardsManager, top, { gap: '0' });
            this.voidTopStock = topStock;
            // 描き直すだけの表示専用のカードは動きなしで置く（動きの最中に描き直しが重なると、要素が消せず壊れる）
            this.withoutAnimation(() => topStock.addCard({ ...last, id: VOID_TOP_ID_OFFSET + last.id }));
        }
        const modalCount = document.getElementById('mj-void-modal-count');
        if (modalCount !== null) {
            modalCount.textContent = `(${cards.length})`;
        }
        if (this.voidModal === null || this.voidModal.hidden) {
            return;
        }
        const list = /** @type {HTMLElement} */ (document.getElementById('mj-void-modal-cards'));
        this.clearListStocks(this.voidListStocks);
        list.replaceChildren();
        for (const card of cards) {
            const item = document.createElement('div');
            item.className = 'mj-void-item';
            const holder = document.createElement('div');
            item.appendChild(holder);
            list.appendChild(item);
            this.addListCards(this.voidListStocks, holder, { gap: '0' }, [{ ...card, id: VOID_LIST_ID_OFFSET + card.id }]);
            if (card.by !== 0) {
                const by = document.createElement('span');
                by.className = 'mj-void-by';
                by.textContent = fmt(_('Banished by ${name}'), { name: this.plainName(card.by) });
                item.appendChild(by);
            }
        }
    }

    /**
     * 広い配置の除外場の専用の列を描く（024 §1.2）。いちばん新しいカードを上に置き、古いカードは準備場と同じ送り（--mj-prep-step）で下へ重ねる。
     * 入りきらないときは、新しい N − 1 枚と「+M」の札（押すと一覧）。
     *
     * @param {HTMLElement} wrap
     * @param {HTMLElement} column
     */
    renderVoidColumn(wrap, column) {
        const newest = [...this.voidCards].reverse();
        const capacity = this.voidColumnCapacity(wrap);
        this.voidCapacity = capacity;
        const folded = newest.length > capacity;
        const shown = folded ? newest.slice(0, Math.max(0, capacity - 1)) : newest;
        if (shown.length > 0) {
            const columnStock = new BgaCards.LineStock(this.cardsManager, column, { gap: '0' });
            this.voidColumnStock = columnStock;
            this.withoutAnimation(() => {
                shown.forEach((card, index) => {
                    columnStock.addCard({ ...card, id: VOID_COLUMN_ID_OFFSET + card.id, stack: shown.length - index });
                });
            });
        }
        if (folded) {
            const more = document.createElement('button');
            more.type = 'button';
            more.className = 'mj-void-more';
            more.textContent = `+${newest.length - shown.length}`;
            more.setAttribute('aria-label', `${_('The void')} (${newest.length})`);
            more.addEventListener('click', () => this.toggleVoid(true));
            column.appendChild(more);
        }
    }

    /**
     * 広い配置の除外場の列に入るカードの枚数 N = floor((列の高さ − 見出し − カードの高さ) / (0.45 × カードの高さ)) + 1（024 §1.2）。
     * 列の高さは 4 段の高さ（実測。まだ測れなければ 4 × cL の高さ + 段の間隔 3 つ）。
     *
     * @param {HTMLElement} wrap
     * @returns {number}
     */
    voidColumnCapacity(wrap) {
        const cl = Number.parseFloat(document.documentElement.style.getPropertyValue('--mj-cw')) || CARD_MIN_WIDE;
        const cardHeight = Math.round(VOID_COLUMN_RATIO * cl) * CARD_ASPECT;
        const measured = wrap.clientHeight;
        const height = measured > 0 ? measured : 4 * cl * CARD_ASPECT + 3 * ROW_GAP;
        const head = (document.getElementById('mj-void-open')?.offsetHeight ?? 0) || 32;
        const available = height - head - VOID_COLUMN_GAP - cardHeight;
        return Math.max(1, Math.floor(available / (0.45 * cardHeight) + 1e-6) + 1);
    }

    /**
     * 011 で足した余りのスロットを、カードが無くなったら畳む（規定枚数 または 最大の埋まったスロット + 1 までにする）。
     * ページ読み込み時のスロット数（setupExplore）と同じ式なので、再読み込みしても同じ見た目になる（009 §8.2）。
     */
    trimRowSlots() {
        for (const cost of COSTS) {
            const stock = this.rowStocks[cost];
            if (stock === undefined) {
                continue;
            }
            const used = stock.getCards().map((/** @type {MjCard} */ c) => int(c.slot ?? 0) + 1);
            const wanted = Math.max(this.rowQuota[cost] ?? 0, ...used);
            for (const slot of [...stock.getSlotsIds()]) {
                if (slot >= wanted) {
                    stock.removeSlot(slot);
                }
            }
        }
        this.updateLayout();
    }

    /** 枚数 0 の山を空枠にし、名前とツールチップの枚数を更新する（009 §8.2、013 §9） */
    updatePileMarks() {
        for (const cost of COSTS) {
            const deck = document.getElementById(`mj-explore-deck-${cost}`);
            deck?.classList.toggle('mj-empty', this.pileCounts[cost] === 0);
            this.describe(deck, fmt(_('Supply pile: Cost ${cost}, ${count} cards left'), { cost, count: this.pileCounts[cost] ?? 0 }));
        }
    }

    // ---- プレイヤーの領域とパネル -----------------------------------------

    /**
     * @param {number} playerId
     * @param {any} data getAllDatas の players[pid]
     */
    setupPlayerArea(playerId, data) {
        const name = this.playerNameHtml(playerId);
        const isAi = isAiId(playerId);
        // 自分の領域（広い配置で、探査場の右に大きく置く。観戦者には無い。023 §2）
        const isMe = !this.bga.players.isCurrentPlayerSpectator() && playerId === int(this.bga.players.getCurrentPlayerId());
        const container = /** @type {HTMLElement} */ (document.getElementById('mj-players'));
        // 整備場（ABYSS を使う卓だけ。ABYSS でない卓には DOM も作らない。022 §4-2 の案 A: 準備場の下）。0 枚のときは hidden で場所を取らない
        const hasDock = abyssEnabled || ((data.dock ?? []).length > 0);
        const dockHtml = hasDock ? `
                <div class="mj-dock-wrap" data-mj-dock-pid="${playerId}" hidden>
                    <div id="mj-dock-head-${playerId}" class="mj-dock-head">
                        <span class="mj-dock-title">${_('Dock')}</span>
                        <span id="mj-dock-count-${playerId}" class="mj-count mj-dock-count"></span>
                        <span id="mj-dock-note-${playerId}" class="mj-dock-note" hidden></span>
                    </div>
                    <div id="mj-dock-${playerId}" class="mj-dock"></div>
                </div>` : '';
        // 上から: 名前（AI は「AI」のバッジとダイスの出目つき）→ 山札・裏向きの山 → 準備場 → 整備場（ABYSS）→ お守り → 獲得カード（013 §5.1）。空のものは場所を取らない
        container.insertAdjacentHTML('beforeend', `
            <section id="mj-player-${playerId}" class="mj-player mj-mat mj-scope${isAi ? ' mj-player-ai' : ''}${isMe ? ' mj-player-me' : ''}" data-mj-pid="${playerId}" role="group" aria-label="${escapeHtml(this.plainName(playerId))}">
                <h3 class="mj-player-name${isDimColor(name) ? ' mj-name-dim' : ''}">${name}${isAi ? ` <span class="mj-ai-badge">${_('AI')}</span>` : ''}</h3>
                ${isAi ? `<div id="mj-ai-dice" class="mj-ai-dice" hidden></div>` : ''}
                <div class="mj-player-piles">
                    <div class="mj-deck-wrap">
                        <div id="mj-deck-${playerId}" class="mj-pile mj-deck"></div>
                    </div>
                    <div class="mj-facedown-wrap" hidden>
                        <div id="mj-facedown-${playerId}" class="mj-pile mj-facedown"></div>
                    </div>
                </div>
                <div class="mj-prep-wrap">
                    <div id="mj-prep-${playerId}" class="mj-prep"></div>
                </div>${dockHtml}
                <div class="mj-charm-wrap" hidden>
                    <div id="mj-charm-${playerId}" class="mj-charm"></div>
                </div>
                <div class="mj-acquired-wrap" hidden>
                    <div id="mj-acquired-${playerId}" class="mj-acquired"></div>
                </div>
            </section>`);

        const root = /** @type {HTMLElement} */ (document.getElementById(`mj-player-${playerId}`));
        const el = (/** @type {string} */ id) => /** @type {HTMLElement} */ (document.getElementById(`${id}-${playerId}`));
        const counter = { show: true, position: 'bottom', extraClasses: 'mj-count' };
        const deckCount = int(data.deckCount ?? 0);
        const facedownCount = int(data.facedownCount ?? 0);
        const prep = /** @type {any[]} */ (data.prep ?? []);
        const acquired = /** @type {any[]} */ (data.acquired ?? []);

        /** @type {PlayerArea} */
        const area = {
            root,
            deck: this.registerStock(new BgaCards.Deck(this.cardsManager, el('mj-deck'), { cardNumber: deckCount, counter, ...SELECTION_STYLES })),
            facedown: this.registerStock(new BgaCards.Deck(this.cardsManager, el('mj-facedown'), { cardNumber: facedownCount, counter, ...SELECTION_STYLES })),
            prep: this.registerStock(new BgaCards.LineStock(this.cardsManager, el('mj-prep'), { direction: 'column', wrap: 'nowrap', gap: '0', ...SELECTION_STYLES })),
            acquired: this.registerStock(new BgaCards.AllVisibleDeck(this.cardsManager, el('mj-acquired'), { shift: '14px', direction: 'horizontal', ...SELECTION_STYLES })),
            charm: this.registerStock(new BgaCards.LineStock(this.cardsManager, el('mj-charm'), { gap: '0', ...SELECTION_STYLES })),
            facedownWrap: /** @type {HTMLElement} */ (el('mj-facedown').parentElement),
            charmWrap: /** @type {HTMLElement} */ (el('mj-charm').parentElement),
            acquiredWrap: /** @type {HTMLElement} */ (el('mj-acquired').parentElement),
        };
        if (hasDock) {
            // 整備した順（order の昇順）に左から並べる。折り返す。選択の枠・記号は準備場・列と同じ（後の選択のタスクが使う）
            area.dock = this.registerStock(new BgaCards.LineStock(this.cardsManager, el('mj-dock'), {
                direction: 'row',
                wrap: 'wrap',
                gap: '3px',
                center: false,
                sort: (/** @type {MjCard} */ a, /** @type {MjCard} */ b) => (a.order ?? 0) - (b.order ?? 0),
                ...SELECTION_STYLES,
            }));
            area.dockWrap = /** @type {HTMLElement} */ (el('mj-dock').parentElement);
            this.bga.gameui.addTooltip(`mj-dock-head-${playerId}`, _('Docked effects work while the cards are here.'), '');
        }
        this.areas[playerId] = area;

        // 新しいカードほど上（先頭）。準備した順の逆に並べる
        for (const entry of [...prep].sort((a, b) => int(b.order) - int(a.order))) {
            area.prep.addCards(this.prepEntryCards(entry));
        }
        area.acquired.addCards(acquired.map((c) => this.toCard(c)));

        if (hasDock) {
            this.dockEntries[playerId] = (/** @type {any[]} */ (data.dock ?? [])).map((entry) => ({
                id: int(entry.card.id), cardNo: int(entry.card.cardNo), art: int(entry.card.art), sideways: entry.sideways === true, order: int(entry.order),
            })).sort((a, b) => a.order - b.order);
            this.renderDock(playerId);
        }

        this.stats[playerId] = {
            deckCount,
            facedownCount,
            dockCount: (this.dockEntries[playerId] ?? []).length,
            acquiredCount: int(data.acquiredCount ?? acquired.length),
            prepCount: int(data.prepCount ?? prep.length),
            prepFinished: data.prepFinished === true,
            isHalved: data.isHalved === true,
            outputNow: int(data.outputNow ?? data.output ?? 0),
            output: data.output === null || data.output === undefined ? null : int(data.output),
            fame: data.fame === null || data.fame === undefined ? null : int(data.fame),
        };

        // 数値はパネルだけに出す（013 §4）。AI のパネルの要素が取れなければ、AI の領域の見出しの下に同じ内容を出す（020 §6-6）
        let panel = this.panelElement(playerId);
        if (panel === null) {
            root.querySelector('.mj-player-name')?.insertAdjacentHTML('afterend', `<div class="mj-panel-ai-inline"></div>`);
            panel = /** @type {HTMLElement} */ (root.querySelector('.mj-panel-ai-inline'));
        }
        // 5〜6 人は、モバイル（幅 600 px 未満）でパネルの状態の文字をアイコンに寄せる（CSS。022 §6-4。文字は aria-label と tooltip に残る）
        panel.insertAdjacentHTML('beforeend', `<div class="mj-panel${this.playerCount >= 5 ? ' mj-panel-many' : ''}">${this.statsHtml(playerId)}</div>`);
        // 数値の説明は BGA のツールチップで出す（title は使わない。014 §3）。要素は setup で 1 度だけ作る
        for (const node of panel.querySelectorAll('.mj-stat[id]')) {
            this.bga.gameui.addTooltip(node.id, /** @type {HTMLElement} */ (node).dataset.mjTip ?? '', '');
        }

        this.describe(el('mj-facedown'), _('Face-down cards drawn when stopping: not counted, not revealed'));
        this.describe(el('mj-charm'), _('Amulet'), false);
        this.describe(el('mj-acquired'), _('Cards gained this round'), false);
        this.describePiles(playerId);
        this.syncVisibility(playerId);
    }

    /**
     * AI のプレイヤーパネルを作る（公式の addAutomataPlayerPanel(id, name, { color, iconClass, score })。020 §1-2・§6-6）。
     * 公式のページは、この ID で getElement が使えるかを書いていない（panelElement が確かめる）。
     * 得点（score）は渡さない（公式: 省略すると「-」）。AI は BGA の順位に載らず、作ったパネルの得点を後から更新する方法も
     * 公式のページに書かれていないので、終了時に古い数字が残らないようにする。AI の名声は、人と同じ数値の欄（statsHtml）に出る。
     * この関数がない環境では何もしない（パネルの要素が取れないときと同じく、AI の領域の見出しの下に数値を出す）。
     *
     * @param {number} playerId
     * @param {any} data gamedatas.players[AI]（{ id, name, color, score }）
     */
    addAiPanel(playerId, data) {
        const panels = /** @type {any} */ (this.bga.playerPanels);
        if (typeof panels.addAutomataPlayerPanel !== 'function') {
            return;
        }
        const color = typeof data.color === 'string' && /^[0-9a-f]{6}$/i.test(data.color) ? data.color : '000000';
        panels.addAutomataPlayerPanel(playerId, String(data.name ?? 'AI'), { color, iconClass: 'mj-ai-avatar' });
    }

    /**
     * プレイヤーパネルの中身の要素。AI のパネルで取れなければ null（呼び出し側が代わりの形にする）。
     *
     * @param {number} playerId
     * @returns {HTMLElement | null}
     */
    panelElement(playerId) {
        try {
            const element = this.bga.playerPanels.getElement(playerId);
            return element instanceof HTMLElement ? element : null;
        } catch (error) {
            if (isAiId(playerId)) {
                return null;
            }
            throw error;
        }
    }

    /**
     * 通知・gamedatas の直前の出目を画面の形にする。形が違えば null。
     *
     * @param {any} raw { die, prep_count, choice }
     * @returns {AiRoll | null}
     */
    toAiRoll(raw) {
        if (raw === undefined || raw === null || (raw.choice !== 'draw' && raw.choice !== 'stop')) {
            return null;
        }
        return { die: int(raw.die), prepCount: int(raw.prep_count), choice: raw.choice };
    }

    /**
     * AI の領域のダイスの表示を、直前の出目（this.aiRoll）に合わせる。出目は文字（CSS の四角に数字）、枚数・結果も文字。
     * 振った直後（animate）だけ、約 0.5 秒転がしてから確定する。まだ振っていなければ場所を取らない。
     *
     * @param {boolean} animate
     */
    async renderAiDice(animate) {
        const holder = document.getElementById('mj-ai-dice');
        const roll = this.aiRoll;
        if (holder === null) {
            return;
        }
        if (roll === null) {
            holder.hidden = true;
            holder.replaceChildren();
            return;
        }
        const choice = roll.choice === 'draw' ? _('Draw') : _('Stop');
        const text = fmt(_('AI rolled ${die} with ${count} cards in rig: ${choice}'), { die: roll.die, count: roll.prepCount, choice });
        holder.hidden = false;
        holder.setAttribute('role', 'group');
        holder.setAttribute('aria-label', text);
        holder.innerHTML = `<span class="mj-die" data-mj-die="${roll.die}" aria-hidden="true"><b>${roll.die}</b></span>`
            + `<span class="mj-ai-dice-rig" aria-hidden="true"><svg class="mj-card-icon" viewBox="0 0 12 17" width="12" height="17"><rect x="1" y="1" width="10" height="15" rx="1.8" fill="none" stroke="currentColor" stroke-width="1.6"/></svg><b>${roll.prepCount}</b></span>`
            + `<span class="mj-ai-dice-choice" data-mj-choice="${roll.choice}" aria-hidden="true">${choice}</span>`;
        // ツールチップは id のある要素に付ける。付け直すときは前のものを外す
        /** @type {any} */ (this.bga.gameui).removeTooltip?.('mj-ai-dice');
        this.bga.gameui.addTooltip('mj-ai-dice', text, '');
        if (animate && this.animationsOn()) {
            holder.classList.add('mj-ai-dice-rolling');
            await new Promise((resolve) => setTimeout(resolve, AI_DICE_MS));
            holder.classList.remove('mj-ai-dice-rolling');
        }
    }

    /**
     * 「2 人とも AI に負け」を、結果（終了後の領域）の見出しに文で出す。そうでなければ何も出さない（空の領域を作らない）。
     */
    renderAiOutcome() {
        const root = document.getElementById('mj-final');
        const outcome = this.aiOutcome;
        document.getElementById('mj-ai-outcome')?.remove();
        if (root === null || outcome === null || !outcome.bothLost) {
            return;
        }
        root.insertAdjacentHTML('afterbegin', `<h2 id="mj-ai-outcome" class="mj-ai-outcome mj-mat">${escapeHtml(fmt(_('Both players scored less than the AI (${ai_fame} Fame)'), { ai_fame: outcome.aiFame }))}</h2>`);
    }

    /**
     * 山札のアクセシブルな名前とツールチップ（枚数つき）。
     *
     * @param {number} playerId
     */
    describePiles(playerId) {
        const s = this.stats[playerId];
        if (s !== undefined) {
            this.describe(document.getElementById(`mj-deck-${playerId}`), `${_('Your deck')} (${s.deckCount})`);
        }
    }

    /**
     * 空のものを隠す（裏向きの山・獲得カード・お守り）。カードを加える直前に呼んで、移動先を先に見えるようにする（013 §5.2）。
     *
     * @param {number} playerId
     */
    syncVisibility(playerId) {
        const area = this.areas[playerId];
        const s = this.stats[playerId];
        if (area === undefined || s === undefined) {
            return;
        }
        area.facedownWrap.hidden = s.facedownCount <= 0;
        area.acquiredWrap.hidden = s.acquiredCount <= 0 && area.acquired.getCards().length === 0;
        area.charmWrap.hidden = !this.holdsAmulet(playerId);
    }

    /**
     * 準備場の 1 項目（本体＋付加カード）を、表示用のカードの並びにする。
     *
     * @param {{ card: any, order: number, sideways?: boolean, attached?: any[] }} entry
     * @returns {MjCard[]}
     */
    prepEntryCards(entry) {
        const attached = entry.attached ?? [];
        const host = this.toCard(entry.card, { stack: int(entry.order) * STACK_STEP, sideways: entry.sideways === true, hasAttached: attached.length > 0 });
        return [host, ...attached.map((a, i) => this.toCard(a, { attachedTo: int(host.id), stack: int(entry.order) * STACK_STEP + attachedStackOffset(i + 1) }))];
    }

    /**
     * ゲーム終了時に、プレイヤーのデッキ全体のカードを領域の下に並べる（009 §8.5）。
     * 盤面のカードと ID が重ならないよう、表示用の ID をずらす。一覧は stock を登録せず、効果の選択の対象にしない。
     *
     * @param {number} playerId
     * @param {{ id: number, cardNo: number, art: number }[]} cards カード番号の昇順
     * @param {TieSummary | undefined} [summary] 同点処理の内訳
     */
    showFinalDeck(playerId, cards, summary) {
        const root = document.getElementById('mj-final');
        if (root === null || document.getElementById(`mj-final-deck-${playerId}`) !== null) {
            return;
        }
        // 卓の下の全幅の段に、プレイヤーごとにまとめる（013 §5.6）
        const name = this.playerNameHtml(playerId);
        root.insertAdjacentHTML('beforeend', `
            <section class="mj-final-player mj-mat mj-scope" role="group" aria-label="${escapeHtml(fmt(_('Final cards: ${name}'), { name: this.plainName(playerId) }))}">
                <div class="mj-final-head">
                    <h3 class="mj-player-name${isDimColor(name) ? ' mj-name-dim' : ''}">${name}</h3>
                    <span class="mj-label">${_('Final cards')} <span class="mj-final-deck-count">(${cards.length})</span></span>
                </div>
                ${this.tieSummaryHtml(playerId, summary)}
                <div id="mj-final-deck-${playerId}" class="mj-final-deck"></div>
            </section>`);
        if (summary !== undefined) {
            this.bga.gameui.addTooltip(`mj-tie-summary-${playerId}`, this.showsAbyssTie(summary)
                ? _('Tie-breakers, in order: Unknown gained, then fewer Abyss, Laniakea, Virgo Cluster, Milky Way, Solar System cards owned')
                : _('Tie-breakers, in order: Unknown gained, then fewer Laniakea, Virgo Cluster, Milky Way, Solar System cards owned'), '');
        }
        this.addListCards(this.finalDeckStocks, /** @type {HTMLElement} */ (document.getElementById(`mj-final-deck-${playerId}`)), { gap: '4px', wrap: 'wrap' },
            cards.map((c) => this.toCard({ ...c, id: FINAL_DECK_ID_OFFSET + int(c.id) })));
    }

    /**
     * 同点処理の欄に深淵の枚数を出すか（ABYSS を使う卓で、サーバーが枚数を届けたとき。届かなければ 0 と決めつけない。022 §12-1）。
     *
     * @param {TieSummary} summary
     * @returns {summary is TieSummary & { abyss: number }}
     */
    showsAbyssTie(summary) {
        return abyssEnabled && summary.abyss !== undefined;
    }

    /**
     * 同点処理の内訳（未確認帯域の獲得と、デッキの各シンボルの枚数。001 §9-3 の優先順）。地球は同点処理に使わないので薄く表示する。
     *
     * @param {number} playerId
     * @param {TieSummary | undefined} summary
     * @returns {string}
     */
    tieSummaryHtml(playerId, summary) {
        if (summary === undefined) {
            return '';
        }
        const item = (/** @type {string} */ key, /** @type {string} */ value, unused = false) =>
            `<span class="mj-tie-item${unused ? ' mj-tie-unused' : ''}">${termHtml(key, false)}<b>${value}</b></span>`;
        // 深淵のカードの枚数（少ないほうが上。Unknown の次。016 §3-8・022 §12）は、ABYSS を使う卓で、サーバーが値を届けたときだけ出す
        const abyss = this.showsAbyssTie(summary)
            ? `<span class="mj-tie-item">${abyssIconHtml()}<b>${summary.abyss}</b></span>`
            : '';
        return `<div id="mj-tie-summary-${playerId}" class="mj-tie-summary">`
            + item('unknown', summary.unknown ? '✓' : '–')
            + abyss
            + item('laniakea', String(summary.laniakea))
            + item('virgo', String(summary.virgo))
            + item('milky', String(summary.milkyWay))
            + item('solar', String(summary.solar))
            + item('earth', String(summary.earth), true)
            + `</div>`;
    }

    /**
     * 自分の山札の一覧（ゲームオプション 102。009 §8.2.2）。山札の下にボタンを置き、押すと一覧を開く。
     * 一覧は body 直下のオーバーレイ（拡大表示と同じ理由。盤面の contain の外に出す）。カード番号順で、山札の順序は分からない。
     * 一覧は stock を登録せず、効果の選択の対象にしない。
     *
     * @param {number} playerId
     */
    setupDrawPileViewer(playerId) {
        const wrap = document.querySelector(`#mj-deck-${playerId}`)?.parentElement;
        if (wrap === null || wrap === undefined) {
            return;
        }
        // 山札の右上に重ねるアイコンボタン（目の形）。枚数はツールチップとアクセシブルな名前に出す
        wrap.insertAdjacentHTML('beforeend', `<button type="button" id="mj-deck-view" class="mj-deck-view"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" d="M1.5 12S5.5 5 12 5s10.5 7 10.5 7-4 7-10.5 7S1.5 12 1.5 12z"/><circle cx="12" cy="12" r="3.2" fill="currentColor"/></svg></button>`);
        document.body.insertAdjacentHTML('beforeend', `
            <div id="mj-pile-modal" class="mj-pile-modal" hidden>
                <div class="mj-pile-dialog mj-scope" role="dialog" aria-modal="true" aria-label="${_('My deck')}">
                    <div class="mj-pile-dialog-head">
                        <span class="mj-label">${_('My deck')} <span id="mj-pile-modal-count"></span></span>
                        <button type="button" id="mj-pile-close" class="mj-pile-close" aria-label="${_('Close')}">×</button>
                    </div>
                    <p class="mj-pile-note">${_('Sorted by card number. The order of the deck is not shown.')}</p>
                    <div id="mj-pile-modal-cards" class="mj-pile-modal-cards"></div>
                </div>
            </div>`);
        const modal = /** @type {HTMLElement} */ (document.getElementById('mj-pile-modal'));
        this.drawPileModal = modal;
        document.getElementById('mj-deck-view')?.addEventListener('click', () => this.toggleDrawPile(true));
        document.getElementById('mj-pile-close')?.addEventListener('click', () => this.toggleDrawPile(false));
        // 外側（背景）のタップ・クリックで閉じる
        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                this.toggleDrawPile(false);
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !modal.hidden) {
                this.toggleDrawPile(false);
            }
        });
        this.refreshDrawPile();
    }

    /**
     * @param {boolean} open
     */
    toggleDrawPile(open) {
        if (this.drawPileModal === null) {
            return;
        }
        this.drawPileModal.hidden = !open;
        if (open) {
            this.hideZoom();
            this.refreshDrawPile();
        }
    }

    /** ボタンの枚数を更新し、一覧が開いていれば描き直す */
    refreshDrawPile() {
        const cards = this.myDrawPile ?? [];
        const button = document.getElementById('mj-deck-view');
        this.describe(button, `${_('View my deck')} (${cards.length})`);
        const modal = this.drawPileModal;
        if (modal === null || modal.hidden) {
            return;
        }
        const count = document.getElementById('mj-pile-modal-count');
        if (count !== null) {
            count.textContent = `(${cards.length})`;
        }
        const holder = /** @type {HTMLElement} */ (document.getElementById('mj-pile-modal-cards'));
        this.clearListStocks(this.pileListStocks);
        holder.replaceChildren();
        this.addListCards(this.pileListStocks, holder, { gap: '4px', wrap: 'wrap' }, cards.map((c) => this.toCard({ ...c, id: DRAW_PILE_ID_OFFSET + int(c.id) })));
    }

    /** 山札の一覧（N36）。山札の持ち主にだけ届く */
    async notif_drawPileUpdate(/** @type {{ cards: { id: number, cardNo: number, art: number }[] }} */ args) {
        if (this.drawPileModal === null) {
            return;
        }
        this.myDrawPile = args.cards;
        this.refreshDrawPile();
    }

    /**
     * お守りを置く（022 §7）。charm は（弱）（お守りが 1 枚の卓はその 1 枚）、charmStrong は（強）で、ない卓は null（021 §8-1b・§16）。
     * 強弱の名札は、お守りが 2 枚の卓（charmStrong がある卓）だけに出す。
     *
     * @param {{ card: any, holder: number } | null | undefined} charm
     * @param {{ card: any, holder: number } | null | undefined} [charmStrong]
     */
    setupAmulets(charm, charmStrong) {
        this.amuletTags = !!charm && !!charmStrong;
        for (const [entry, strong] of /** @type {[any, boolean][]} */ ([[charmStrong, true], [charm, false]])) {
            if (!entry) {
                continue;
            }
            const card = this.toCard(entry.card);
            const cardId = int(card.id);
            const holder = int(entry.holder);
            this.amulets[cardId] = { holder, strong };
            this.syncVisibility(holder);
            this.areas[holder]?.charm.addCard(card);
            this.placeAmuletTag(cardId, holder);
        }
    }

    /**
     * そのプレイヤーがお守りを持っているか。
     *
     * @param {number} playerId
     * @returns {boolean}
     */
    holdsAmulet(playerId) {
        return Object.values(this.amulets).some((a) => a.holder === playerId);
    }

    /**
     * 強弱の名札（文字。022 §7-1）を、持ち主の領域のお守りの下に置く（なければ作る。ツールチップは作るときに 1 度だけ付ける）。名札のない卓では何もしない。
     *
     * @param {number} cardId
     * @param {number} holder
     */
    placeAmuletTag(cardId, holder) {
        const amulet = this.amulets[cardId];
        const wrap = this.areas[holder]?.charmWrap;
        if (!this.amuletTags || amulet === undefined || wrap === undefined) {
            return;
        }
        const id = `mj-amulet-tag-${cardId}`;
        let tag = document.getElementById(id);
        if (tag === null) {
            tag = document.createElement('div');
            tag.id = id;
            tag.className = `mj-amulet-tag${amulet.strong ? ' mj-amulet-tag-strong' : ''}`;
            tag.textContent = amulet.strong ? _('Strong Amulet') : _('Amulet');
            wrap.append(tag);
            this.bga.gameui.addTooltip(id, amulet.strong
                ? _('Strong Amulet: its holder goes first among ties, and effects resolve starting from its holder.')
                : _('Amulet: at the Return phase it goes to the player with the second lowest Output, and the Strong Amulet to the lowest.'), '');
        } else if (tag.parentElement !== wrap) {
            wrap.append(tag);
        }
    }

    /**
     * プレイヤーパネルに入れる数値の HTML（013 §4）。数値はパネルだけに出し、領域の見出しには出さない。
     * 項目: 探査出力・準備枚数・状態（✓ / ■ Stopped / Drew alone / #N）・名声（オプション時）。
     * 更新は data-mj-pid と data-mj-stat で探して書き換える。
     *
     * @param {number} playerId
     * @returns {string}
     */
    statsHtml(playerId) {
        const stat = (/** @type {string} */ key, /** @type {string} */ title, /** @type {string} */ inner, hidden = false) =>
            `<span id="mj-stat-${playerId}-${key}" class="mj-stat" data-mj-pid="${playerId}" data-mj-stat="${key}" data-mj-tip="${escapeHtml(title)}"${hidden ? ' hidden' : ''}>${inner}</span>`;
        const icon = (/** @type {string} */ name, /** @type {string} */ label) =>
            `<span class="mj-icon mj-icon-${name}" role="img" aria-label="${label}"></span>`;
        // 小さなカード形のアイコン（準備枚数）
        const cardIcon = `<svg class="mj-card-icon" viewBox="0 0 12 17" width="12" height="17" role="img" aria-label="${_('Rig size')}"><rect x="1" y="1" width="10" height="15" rx="1.8" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M3.5 12.5h5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>`;
        return `<span class="mj-stats">`
            + stat('output', _('Current Output'), `${icon('power', _('Output'))}<b data-mj-val></b>`)
            + stat('prepCount', _('Rig size'), `${cardIcon}<b data-mj-val></b>`)
            + stat('chosen', _('Has chosen'), `<span aria-hidden="true">✓</span> <span class="mj-stat-text" data-mj-label>${_('Chosen')}</span>`, true)
            + stat('prepDone', _('Stopped or bust'), `<span aria-hidden="true" data-mj-mark>■</span> <span class="mj-stat-text" data-mj-text></span>`, true)
            + stat('turn', _('Turn order'), `<b data-mj-val></b>`, true)
            + (abyssEnabled ? stat('suppressed', _('Its Exploring effects are stopped this round'), `<span aria-hidden="true">✕</span> <span data-mj-text></span>`, true) : '')
            + stat('fame', _('Total Fame'), `${icon('fame', _('Fame'))}<b data-mj-val></b>`, true)
            + `</span>`;
    }

    refreshAllStats() {
        for (const playerId of Object.keys(this.stats).map(int)) {
            this.refreshStats(playerId);
        }
    }

    /**
     * 名声は、サーバーが値を送ったとき（オプション有効）だけ、プレイヤーにだけ出す。
     * 観戦者には終了後の最終得点だけを出す（009 No.15）。
     *
     * @param {number} playerId
     */
    refreshStats(playerId) {
        const s = this.stats[playerId];
        if (s === undefined) {
            return;
        }
        const isSpectator = this.bga.players.isCurrentPlayerSpectator();
        const showFame = s.fame !== null && (!isSpectator || this.gameEnded);
        const turnIndex = this.exploreOrder.indexOf(playerId);
        /** @type {Record<string, [boolean, string]>} */
        const view = {
            prepCount: [true, String(s.prepCount)],
            output: [true, (s.output ?? s.outputNow) + (s.output !== null && s.isHalved ? ' (÷2)' : '')],
            fame: [showFame, String(s.fame ?? '')],
            chosen: [this.chosen.has(playerId), ''],
            prepDone: [!this.prepOver && (s.prepFinished || s.isHalved), s.prepFinished ? _('Stopped') : _('Bust')],
            turn: [turnIndex >= 0, `#${turnIndex + 1}`],
            suppressed: [this.exploreSuppressed.has(playerId), _('Effects stopped')],
        };
        for (const node of document.querySelectorAll(`[data-mj-pid="${playerId}"][data-mj-stat]`)) {
            const element = /** @type {HTMLElement} */ (node);
            const entry = view[element.dataset.mjStat ?? ''];
            if (entry === undefined) {
                continue;
            }
            element.hidden = !entry[0];
            const val = element.querySelector('[data-mj-val]');
            if (val !== null) {
                val.textContent = entry[1];
            }
            const text = element.querySelector('[data-mj-text]');
            if (text !== null) {
                text.textContent = entry[1];
            }
            // 状態の文字を畳んだ表示（5〜6 人のモバイル）でも読めるように、aria-label と、準備失敗の印の種類を持たせる。2〜4 人の卓の DOM は変えない
            if (this.playerCount >= 5 && (element.dataset.mjStat === 'chosen' || element.dataset.mjStat === 'prepDone')) {
                element.setAttribute('role', 'img');
                element.setAttribute('aria-label', element.dataset.mjStat === 'chosen' ? _('Chosen') : entry[1]);
                if (element.dataset.mjStat === 'prepDone') {
                    element.dataset.mjKind = s.prepFinished ? 'stopped' : 'bust';
                }
            }
        }
        this.areas[playerId]?.root.classList.toggle('mj-active-turn', this.exploreIndex >= 0 && this.exploreOrder[this.exploreIndex] === playerId);
    }

    // ---- カード要素 -------------------------------------------------------

    /**
     * 通知・getAllDatas のカードを表示用に整える。
     *
     * @param {{ id: number | string, cardNo: number, art: number }} raw
     * @param {Partial<MjCard>} [extra]
     * @returns {MjCard}
     */
    toCard(raw, extra = {}) {
        return { id: int(raw.id), cardNo: int(raw.cardNo), art: int(raw.art), ...extra };
    }

    /**
     * @template T
     * @param {T} stock
     * @returns {T}
     */
    registerStock(stock) {
        this.allStocks.push(stock);
        return stock;
    }

    /**
     * カード ID から、いまどの stock にあるかを探す。
     *
     * @param {number} cardId
     * @returns {{ stock: any, card: MjCard } | null}
     */
    locate(cardId) {
        for (const stock of this.allStocks) {
            const card = stock.getCards().find((/** @type {MjCard} */ c) => c.id === cardId);
            if (card !== undefined) {
                return { stock, card };
            }
        }
        return null;
    }

    /**
     * 007 が保持した列のカードに、傾き・錠前の印・説明を付ける／外す（009 §8.2）。
     *
     * @param {number} cardId
     * @param {boolean} locked
     */
    markLocked(cardId, locked) {
        const found = this.locate(cardId);
        const div = found?.stock.getCardElement(found.card);
        if (div === undefined || div === null) {
            return;
        }
        div.classList.toggle('mj-locked', locked);
        div.querySelector('.mj-lock')?.remove();
        if (locked) {
            const text = _('Locked by ${card}: other players cannot gain this card').replace('${card}', this.cardNameOf(CARD_TYPE_ID.laserSight));
            div.insertAdjacentHTML('beforeend', `<span class="mj-lock" role="img" aria-label="${text}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 10V7a5 5 0 0 1 10 0v3h1.5A1.5 1.5 0 0 1 20 11.5v9a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 20.5v-9A1.5 1.5 0 0 1 5.5 10zm2.5 0h5V7a2.5 2.5 0 0 0-5 0z"/></svg></span>`);
        }
    }

    /**
     * カード要素に付ける共通の属性（アクセシビリティ、横向き、付加カード）。作成時に 1 回呼ばれる。
     *
     * @param {MjCard} card
     * @param {HTMLDivElement} div
     */
    setupCardDiv(card, div) {
        div.classList.add('mj-card');
        this.applyCardFlags(card, div);
    }

    /**
     * カードの状態に依る属性（読み上げの名前・面の数字・横向き・整備場・付加カード）を、要素に付け直す。冪等。
     * カードが別の置き場所へ移ったとき（準備場 ⇔ 整備場 ⇔ 探査列。作成時の setupDiv は走り直さない）にも呼ぶ。
     *
     * @param {MjCard} card
     * @param {HTMLElement} div
     */
    applyCardFlags(card, div) {
        const inDock = card.dockOf !== undefined;
        if (card.cardNo > 0) {
            div.dataset.mjKey = String(card.cardNo);
            div.dataset.mjFace = String(this.faceIndexOf(card));
            // 英語名を代替テキストにする（009 §6、§11）。整備場の向きは文字でも伝える（022 §4-4。色・回転だけに頼らない）
            const info = this.cardInfo[card.cardNo];
            let state = '';
            if (inDock) {
                state = `, ${this.dockStateText(/** @type {number} */ (card.dockOf), card.sideways === true)}`;
            } else if (card.sideways === true) {
                state = `, ${_('Bust: its Power and effects are ignored')}`;
            }
            div.setAttribute('aria-label', (info === undefined ? `${_('Card')} ${String(card.cardNo).padStart(3, '0')}` : this.cardAriaLabel(info)) + state);
            div.setAttribute('role', 'img');
        }
        // 準備場の重なり順: 後からめくったカードほど前（上）
        div.style.zIndex = card.stack === undefined ? '' : String(card.stack);
        // 数字は盤面用の面の中にある（幅 55 px 未満の整備場の小さいカードは CSS が数字を出さない。022 §4-7・U-11。数字は拡大表示で読む）
        this.renderFaceNumbers(div, card, 0);
        div.classList.toggle('mj-sideways', card.sideways === true);
        div.classList.toggle('mj-in-dock', inDock);
        if (inDock) {
            div.dataset.mjDockOf = String(card.dockOf);
        } else {
            delete div.dataset.mjDockOf;
        }
        div.classList.toggle('mj-attached', card.attachedTo !== undefined && card.attachedTo !== null);
        div.classList.toggle('mj-has-attached', card.hasAttached === true);
        div.querySelectorAll(':scope > .mj-sideways-mark').forEach((mark) => mark.remove());
        if (card.sideways === true) {
            div.insertAdjacentHTML('beforeend', `<span class="mj-sideways-mark" aria-hidden="true"></span>`);
        }
    }

    /**
     * カードの face index（スプライトのセルの番号）。cardInfo の face（絵柄 1 のセル）に、絵柄違い（国旗・乗組員・初期探査船）は
     * 絵柄の番号を足す（019 §3.2）。cardInfo に無いカードは裏面にする。
     *
     * @param {MjCard} card
     * @returns {number}
     */
    faceIndexOf(card) {
        const info = card.cardNo > 0 ? this.cardInfo[card.cardNo] : undefined;
        if (info === undefined || typeof info.face !== 'number') {
            return FACE_BACK;
        }
        return info.face + Math.max(0, card.art - 1);
    }

    // ---- 盤面用の面（023 §5） ------------------------------------------------

    /**
     * 盤面のカードの裏面を作る（bga-cards の setupBackDiv。card_back.webp は 1:1.2）。
     *
     * @param {HTMLDivElement} div bga-cards の裏の面
     */
    setupBoardBack(div) {
        div.classList.add('mj-bfb');
        div.style.setProperty('--bf-back', `url(${this.bga.images.getImgUrl(BOARD_FACE.back)})`);
    }

    /**
     * 盤面用の面の DOM を組む。絵と効果の面は、シートの 1 セルを CSS 変数で渡す（切り出しと拡大は CSS）。
     * 名前・語・数字は翻訳できる文字の層。面の中は全部飾り（aria-hidden。読み上げの名前はカード要素の aria-label）。
     * 大きさは CSS のコンテナ（面の幅）に追従するので、幅が変わっても作り直さない。cardInfo に無いカードは裏面で出す。
     *
     * @param {MjCard} card
     * @param {HTMLDivElement} div
     */
    setupBoardFace(card, div) {
        const info = card.cardNo > 0 ? this.cardInfo[card.cardNo] : undefined;
        if (info === undefined || typeof info.face !== 'number') {
            this.setupBoardBack(div); // cardInfo に無いカードは裏面
            return;
        }
        const face = info.face + Math.max(0, card.art - 1);
        if (boardSheetCell('art', face) === null) {
            // ABYSS を使わない卓の ABYSS のカードなど、絵のシートが無い face は裏面にする（022 §3-3）
            this.setupBoardBack(div);
            return;
        }
        // bga-cards は同じ面に setupFrontDiv を何度も呼ぶことがある。同じ face で作ってあれば、数字だけ更新する
        if (div.dataset.mjBfFace === String(face) && div.querySelector(':scope > .mj-bf-in') !== null) {
            this.renderFaceNumbers(div, card, 0);
            return;
        }
        div.querySelector(':scope > .mj-bf-in')?.remove();
        div.dataset.mjBfFace = String(face);
        const el = (/** @type {string} */ cls, /** @type {string} */ text = '') => {
            const e = document.createElement('div');
            e.className = cls;
            if (text !== '') {
                e.textContent = text;
            }
            return e;
        };
        div.classList.add('mj-bf');
        const multi = info.symbols.length !== 1;
        div.dataset.mjAff = multi ? 'MULTI' : info.symbols[0];
        for (const [kind, prefix] of /** @type {const} */ ([['art', 'a'], ['panel', 'p']])) {
            const cell = boardSheetCell(kind, face);
            if (cell !== null) {
                div.style.setProperty(`--bf-${prefix}img`, `url(${this.bga.images.getImgUrl(cell.file)})`);
                div.style.setProperty(`--bf-${prefix}cols`, String(cell.cols));
                div.style.setProperty(`--bf-${prefix}rows`, String(cell.rows));
                div.style.setProperty(`--bf-${prefix}col`, String(cell.col));
                div.style.setProperty(`--bf-${prefix}row`, String(cell.row));
            }
        }
        const inner = el('mj-bf-in');
        inner.setAttribute('aria-hidden', 'true');
        inner.appendChild(el('mj-bf-art'));
        const name = el('mj-bf-name');
        const nameText = document.createElement('span');
        nameText.textContent = String(info.name);
        name.appendChild(nameText);
        name.style.setProperty('--bf-nf', String(this.boardNameScale(String(info.name))));
        inner.appendChild(name);
        if (typeof info.cost === 'number' && info.cost > 0) {
            inner.appendChild(el('mj-bf-cost', String(info.cost)));
        }
        const band = el('mj-bf-band');
        const stats = el('mj-bf-stats');
        const symbol = document.createElement('span');
        const symbolIndex = multi ? -1 : BOARD_FACE.symbols.order.indexOf(info.symbols[0]);
        if (symbolIndex < 0) {
            symbol.className = 'mj-bf-sym mj-ti mj-ti-common';
        } else {
            symbol.className = 'mj-bf-sym mj-bf-sym-img';
            div.style.setProperty('--bf-symimg', `url(${this.bga.images.getImgUrl(BOARD_FACE.symbols.file)})`);
            div.style.setProperty('--bf-symi', String(symbolIndex));
        }
        stats.appendChild(symbol);
        stats.appendChild(el('mj-bf-num mj-bf-pow', String(info.power)));
        stats.appendChild(el('mj-bf-num mj-bf-fame', String(info.fame)));
        band.appendChild(stats);
        inner.appendChild(band);
        if (info.effects.length > 0 && boardSheetCell('panel', face) !== null) {
            inner.appendChild(el(`mj-bf-fx mj-bf-fx-${Math.min(2, info.effects.length)}`));
        }
        const wordLabels = faceWordLabels();
        for (const word of info.boardWords ?? []) {
            const w = el('mj-bf-word', (wordLabels[word.text] ?? word.text).replace('≧', '≥').replace('≦', '≤'));
            w.style.setProperty('--bf-x', String(word.x));
            w.style.setProperty('--bf-y', String(word.y));
            w.style.setProperty('--bf-size', String(word.size));
            inner.appendChild(w);
        }
        inner.appendChild(el('mj-bf-frame'));
        // 帰還整備の印（cardInfo.returnDock。ABYSS の卓だけにある項目）: 盤面の面の一部として、絵の左下に出す（024 §2）。
        // 大きさは面の幅で CSS が決める（PC の面 18 px・小さい面 14 px・極小の面は出さない）。準備失敗で横向きのカードには CSS が出さない。押せない飾り
        if (info.returnDock === true) {
            const label = escapeHtml(triggerLabels()['return-dock']?.label ?? 'Return Dock');
            inner.insertAdjacentHTML('beforeend', `<span class="mj-return-dock" role="img" aria-label="${label}"><span class="mj-ti mj-ti-return-dock" aria-hidden="true"></span></span>`);
        }
        div.appendChild(inner);
        this.renderFaceNumbers(div, card, 0);
    }

    /**
     * 盤面用の面の探査力・名声の数字を、今の値に更新する（019 §6.2・§9.1 の値と印）。
     * 値は、準備場のカードなら rigCards（効果の適用後）、それ以外は cardInfo の印字の値。準備場の値が印字と違うときは data-mj-changed を付ける
     * （比較する名声は付加カードの印字の名声を足した値）。付加カード・横向きは効果後の値を持たないので、印字の値のまま。
     *
     * @param {HTMLElement} div カード要素（面は子孫）
     * @param {MjCard} card
     * @param {number} attachedFame 本体に付いている付加カードの印字の名声
     */
    renderFaceNumbers(div, card, attachedFame) {
        const info = card.cardNo > 0 ? this.cardInfo[card.cardNo] : undefined;
        if (info === undefined || typeof info.power !== 'number') {
            return;
        }
        // 効果後の値（rigValues）を使うのは準備場のカードだけ（stack を持つ。除外場の列の写しも持つが、ID をずらしてあるので rigValues に当たらない）。
        // 準備場を離れたカード（整備場・除外・探査場の列・獲得・一覧）は、rigValues に前の値が残っていても印字の値で描く（読み込み直した画面と同じ。I-82）
        const live = card.stack !== undefined && card.sideways !== true && (card.attachedTo === undefined || card.attachedTo === null);
        const rig = live ? this.rigValues.get(int(card.id)) : undefined;
        const values = { power: rig?.power ?? info.power, fame: rig?.fame ?? info.fame };
        const printed = { power: info.power, fame: info.fame + attachedFame };
        for (const kind of /** @type {const} */ (['power', 'fame'])) {
            const num = /** @type {HTMLElement | null} */ (div.querySelector(`.mj-bf-${kind === 'power' ? 'pow' : 'fame'}`));
            if (num === null) {
                continue;
            }
            const text = String(values[kind]);
            if (num.textContent !== text) {
                num.textContent = text;
            }
            num.dataset.mjLen = String(Math.min(3, text.length));
            if (rig !== undefined && values[kind] !== printed[kind]) {
                num.dataset.mjChanged = '1';
            } else {
                delete num.dataset.mjChanged;
            }
        }
    }

    /**
     * 盤面用の面の名前の縮め方（BOARD_FACE.nameSteps から、名前の箱に収まる最大の段階。最小でも入らなければ最小。残りは CSS が省略記号で切る）。
     * 設計寸法の大きさで 1 度だけ測り、名前・言語・書体の状態ごとにキャッシュする。
     *
     * @param {string} name
     * @returns {number}
     */
    boardNameScale(name) {
        const key = `${name}|${document.documentElement.lang}|${this.faceFontState()}`;
        const cached = this.boardNameFits.get(key);
        if (cached !== undefined) {
            return cached;
        }
        const probe = document.createElement('span');
        probe.textContent = name;
        probe.style.cssText = `position:absolute;white-space:nowrap;font-weight:800;font-size:${BOARD_FACE.nameSize}px`;
        const stage = this.faceStage();
        stage.appendChild(probe);
        const width = probe.getBoundingClientRect().width;
        probe.remove();
        const steps = BOARD_FACE.nameSteps;
        const f = steps.find((step) => width * step <= BOARD_FACE.nameWidth) ?? steps[steps.length - 1];
        this.boardNameFits.set(key, f);
        return f;
    }

    /** 書体の読み込みが終わったら、盤面用の面の名前の縮め方を測り直す */
    refreshBoardFaceNames() {
        for (const name of document.querySelectorAll('.mj-bf-name')) {
            const text = name.textContent ?? '';
            /** @type {HTMLElement} */ (name).style.setProperty('--bf-nf', String(this.boardNameScale(text)));
        }
    }

    /**
     * 表示を作り直す（横向きなど、作成後に変わった項目を反映する）。
     *
     * @param {number} cardId
     * @param {Partial<MjCard>} change
     */
    async updateCard(cardId, change) {
        const found = this.locate(cardId);
        if (found === null) {
            return;
        }
        const next = { ...found.card, ...change };
        const index = found.stock.getCards().findIndex((/** @type {MjCard} */ c) => c.id === cardId);
        await found.stock.removeCard(found.card);
        await found.stock.addCard(next, { index });
    }

    // ---- 整備場（ABYSS。022 §4） ------------------------------------------------

    /**
     * 整備場のカードの状態の文（読み上げと拡大表示の状態の行。022 §9-2）。準備失敗の横向き（Bust）とは別の状態なので、必ず「In your dock」「In the dock of 名前」を前置する。翻訳の文字列にアポストロフィを入れない（BGA の文字列の抽出で、エスケープした引用符を避けるため）。
     *
     * @param {number} ownerId 整備場の持ち主
     * @param {boolean} sideways
     * @returns {string}
     */
    dockStateText(ownerId, sideways) {
        const mine = !this.bga.players.isCurrentPlayerSpectator() && ownerId === int(this.bga.players.getCurrentPlayerId());
        if (mine) {
            return sideways
                ? _('In your dock · Sideways: not shuffled into your deck this Return phase')
                : _('In your dock · Upright: will be shuffled into your deck at the next Return phase');
        }
        const name = this.plainName(ownerId);
        return fmt(sideways
            ? _('In the dock of ${name} · Sideways: not shuffled into their deck this Return phase')
            : _('In the dock of ${name} · Upright: will be shuffled into their deck at the next Return phase'), { name });
    }

    /**
     * 整備場の 1 件を、盤面のカードにする。
     *
     * @param {{ id: number, cardNo: number, art: number, sideways: boolean, order: number }} entry
     * @param {number} playerId
     * @returns {MjCard}
     */
    dockCardOf(entry, playerId) {
        return { id: entry.id, cardNo: entry.cardNo, art: entry.art, sideways: entry.sideways, dockOf: playerId, order: entry.order };
    }

    /**
     * 画面に出す整備場のカード（畳んでいるときは左から 5 枚。022 §4-5）。
     *
     * @param {number} playerId
     */
    shownDockEntries(playerId) {
        const entries = this.dockEntries[playerId] ?? [];
        return !this.dockExpanded && entries.length > DOCK_FOLD_MAX ? entries.slice(0, DOCK_FOLD_SHOWN) : entries;
    }

    /**
     * 整備場を畳まずに全部並べる／畳み直す（022 §4-5。整備場のカードを選ぶ状態の間は、選べないカードが隠れないように全部並べる）。
     *
     * @param {boolean} expanded
     */
    setDockExpanded(expanded) {
        if (this.dockExpanded === expanded) {
            return;
        }
        this.dockExpanded = expanded;
        for (const playerId of Object.keys(this.dockEntries)) {
            this.renderDock(int(playerId));
        }
    }

    /**
     * 整備場の画面を this.dockEntries に合わせる（見えるカードの出し入れ・向き・見出し・「+N」の札）。アニメーションは付けない
     * （移動のアニメーションは通知の受け口が先に済ませ、これは最後の整合に使う）。整備場が 0 枚なら、見出しも含めて隠して場所を取らない（013 §5.2）。
     *
     * @param {number} playerId
     */
    renderDock(playerId) {
        const area = this.areas[playerId];
        const stock = area?.dock;
        const wrap = area?.dockWrap;
        if (area === undefined || stock === undefined || wrap === undefined) {
            return;
        }
        const entries = this.dockEntries[playerId] ?? [];
        const shown = this.shownDockEntries(playerId);
        const shownIds = new Set(shown.map((entry) => entry.id));
        for (const card of [...stock.getCards()]) {
            if (!shownIds.has(int(card.id))) {
                stock.removeCard(card);
            }
        }
        wrap.hidden = entries.length === 0;
        for (const entry of shown) {
            const card = this.dockCardOf(entry, playerId);
            const current = /** @type {MjCard | undefined} */ (stock.getCards().find((/** @type {MjCard} */ c) => int(c.id) === entry.id));
            if (current === undefined) {
                stock.addCard(card);
            } else if (current.order !== card.order) {
                // 整備した順が変わった（最後尾へ動いた）。並べ直すので入れ直す
                stock.removeCard(current);
                stock.addCard(card);
            } else if (current.sideways !== card.sideways) {
                this.turnDockCard(playerId, card);
            }
        }
        const sidewaysCount = entries.filter((entry) => entry.sideways).length;
        const count = document.getElementById(`mj-dock-count-${playerId}`);
        if (count !== null) {
            count.textContent = String(entries.length);
        }
        const note = document.getElementById(`mj-dock-note-${playerId}`);
        if (note !== null) {
            note.hidden = sidewaysCount === 0;
            note.textContent = sidewaysCount === 0 ? '' : fmt(_('${count} sideways'), { count: sidewaysCount });
        }
        this.describe(stock.getElement(), `${_('Dock')} (${entries.length})`, false);
        // 「+N」の札は、カードと同じ流れの最後（stock の最後の子。bga-cards の挿入位置の計算はカードの数だけを見るので、最後に置いておけば崩れない）
        const element = /** @type {HTMLElement} */ (stock.getElement());
        let more = /** @type {HTMLElement | null} */ (element.querySelector(':scope > .mj-dock-more'));
        const hidden = entries.length - shown.length;
        if (hidden <= 0) {
            more?.remove();
        } else {
            if (more === null) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'mj-dock-more';
                button.addEventListener('click', () => this.toggleDock(true, playerId));
                more = button;
            }
            more.textContent = `+${hidden}`;
            more.setAttribute('aria-label', fmt(_('Show all ${count} cards in the dock'), { count: entries.length }));
            element.appendChild(more);
        }
        const s = this.stats[playerId];
        if (s !== undefined) {
            s.dockCount = entries.length;
        }
        if (this.dockModalPlayer === playerId) {
            this.renderDockModal();
        }
    }

    /**
     * 整備場のカードの向きを変える。回転は bga-cards の CSS の transition（updateCardInformations が回転の変数を書き換える）。
     * クラスの切り替えだけで、同じ stock の再配置を起こさない（022 §4-8）。アニメーションを切っているときは、transition を一瞬止めて即時にする。
     *
     * @param {number} playerId
     * @param {MjCard} card 新しい向きのカード
     */
    turnDockCard(playerId, card) {
        const stock = this.areas[playerId]?.dock;
        const element = stock?.getCardElement(card);
        if (stock === undefined || element === undefined || element === null) {
            return;
        }
        const sides = /** @type {HTMLElement | null} */ (element.querySelector(':scope > .bga-cards_card-sides'));
        const instant = !this.animationsOn();
        if (instant && sides !== null) {
            sides.style.transition = 'none';
        }
        this.cardsManager.updateCardInformations(card);
        this.applyCardFlags(card, element);
        if (instant && sides !== null) {
            void sides.offsetWidth; // 変更を反映させてから transition を戻す
            sides.style.transition = '';
        }
    }

    /**
     * 見えている要素だけを返す（見えない要素を出発点にすると、画面の隅から飛んでくる）。
     *
     * @param {HTMLElement | null | undefined} element
     * @returns {HTMLElement | undefined}
     */
    visibleElement(element) {
        return element !== null && element !== undefined && element.getClientRects().length > 0 ? element : undefined;
    }

    /**
     * 整備の元の場所（通知 cardDocked の from）に当たる要素。元のカードが盤面にないとき（山札・除外場）の、飛んでくる出発点。
     *
     * @param {number} playerId
     * @param {string} from
     * @returns {HTMLElement | undefined}
     */
    dockFromElement(playerId, from) {
        const area = this.areas[playerId];
        switch (from) {
            case 'rig':
                return this.visibleElement(area?.prep.getElement());
            case 'deck':
            case 'deckTop':
                return this.visibleElement(area?.deck.getElement());
            case 'gained':
                return this.visibleElement(area?.acquired.getElement());
            case 'void':
                return this.visibleElement(document.getElementById('mj-void-top')) ?? this.visibleElement(document.getElementById('mj-void-column')) ?? this.visibleElement(document.getElementById('mj-void-wrap'));
            default:
                return undefined;
        }
    }

    /**
     * 整備場の一覧（山札・除外場の一覧と同じ部品。022 §4-5）。ABYSS を使う卓だけ作る。拡大表示（setupZoom）より先に作る。
     */
    setupDockModal() {
        if (!abyssEnabled && Object.keys(this.dockEntries).length === 0) {
            return;
        }
        document.body.insertAdjacentHTML('beforeend', `
            <div id="mj-dock-modal" class="mj-pile-modal" hidden>
                <div class="mj-pile-dialog mj-scope" role="dialog" aria-modal="true" aria-label="${_('Dock')}">
                    <div class="mj-pile-dialog-head">
                        <span class="mj-label"><span id="mj-dock-modal-title">${_('Dock')}</span> <span id="mj-dock-modal-count"></span></span>
                        <button type="button" id="mj-dock-close" class="mj-pile-close" aria-label="${_('Close')}">×</button>
                    </div>
                    <p class="mj-pile-note">${_('In the order they were docked, from the left.')}</p>
                    <div id="mj-dock-modal-cards" class="mj-dock-list"></div>
                </div>
            </div>`);
        const modal = /** @type {HTMLElement} */ (document.getElementById('mj-dock-modal'));
        this.dockModal = modal;
        document.getElementById('mj-dock-close')?.addEventListener('click', () => this.toggleDock(false));
        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                this.toggleDock(false);
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !modal.hidden) {
                this.toggleDock(false);
            }
        });
    }

    /**
     * @param {boolean} open
     * @param {number} [playerId] 開くときの持ち主
     */
    toggleDock(open, playerId) {
        if (this.dockModal === null) {
            return;
        }
        this.dockModalPlayer = open && playerId !== undefined ? playerId : null;
        this.dockModal.hidden = !open;
        if (open) {
            this.hideZoom();
            this.renderDockModal();
        }
    }

    /** 整備場の一覧を、開いている持ち主の整備場（整備した順・向きつき）に合わせて描き直す。向きは文字でも添える（色・回転だけに頼らない） */
    renderDockModal() {
        const playerId = this.dockModalPlayer;
        if (this.dockModal === null || this.dockModal.hidden || playerId === null) {
            return;
        }
        const entries = this.dockEntries[playerId] ?? [];
        const title = document.getElementById('mj-dock-modal-title');
        if (title !== null) {
            title.textContent = fmt(_('Dock of ${name}'), { name: this.plainName(playerId) });
        }
        const count = document.getElementById('mj-dock-modal-count');
        if (count !== null) {
            count.textContent = `(${entries.length})`;
        }
        const list = /** @type {HTMLElement} */ (document.getElementById('mj-dock-modal-cards'));
        this.clearListStocks(this.dockListStocks);
        list.replaceChildren();
        for (const entry of entries) {
            const item = document.createElement('div');
            item.className = 'mj-dock-item';
            const holder = document.createElement('div');
            item.appendChild(holder);
            list.appendChild(item);
            this.addListCards(this.dockListStocks, holder, { gap: '0' }, [{ ...this.dockCardOf(entry, playerId), id: DOCK_LIST_ID_OFFSET + entry.id }]);
            const state = document.createElement('span');
            state.className = 'mj-dock-item-state';
            state.textContent = entry.sideways ? _('Sideways') : _('Upright');
            item.appendChild(state);
        }
    }

    /**
     * 整備した（cardDocked）。カードを元の場所から整備場の最後尾へ動かす。複数枚（帰還整備）は同時に。
     * 元のカードが盤面にあれば（準備場・獲得カード）そこから、なければ（山札・除外場）元の場所の要素から飛んでくる。畳みで隠れる位置のカードは、整備場の札へ飛ぶ。
     *
     * @param {{ player_id: number, cards: { id: number, cardNo: number, art: number }[], from?: string, sideways?: boolean, orders?: number[] }} args
     */
    async notif_cardDocked(args) {
        const playerId = int(args.player_id);
        const area = this.areas[playerId];
        const stock = area?.dock;
        if (area === undefined || stock === undefined || area.dockWrap === undefined) {
            return;
        }
        const entries = this.dockEntries[playerId] ?? (this.dockEntries[playerId] = []);
        const sideways = args.sideways !== false;
        let lastOrder = Math.max(0, ...entries.map((entry) => entry.order));
        const added = args.cards.map((raw, index) => {
            const id = int(raw.id);
            const old = entries.findIndex((entry) => entry.id === id);
            if (old >= 0) {
                entries.splice(old, 1);
            }
            const given = args.orders?.[index];
            lastOrder = given === undefined ? lastOrder + 1 : int(given);
            const entry = { id, cardNo: int(raw.cardNo), art: int(raw.art), sideways, order: lastOrder };
            entries.push(entry);
            return entry;
        });
        entries.sort((a, b) => a.order - b.order);
        const shownIds = new Set(this.shownDockEntries(playerId).map((entry) => entry.id));
        area.dockWrap.hidden = false; // 移動先を先に見えるようにする（013 §5.2）
        const from = String(args.from ?? '');
        /** @type {Promise<unknown>[]} */
        const moves = [];
        for (const entry of added) {
            const card = this.dockCardOf(entry, playerId);
            let found = this.locate(entry.id);
            if (found !== null && found.stock === stock) {
                // 整備場の中で最後尾へ動く。入れ直す
                stock.removeCard(found.card);
                found = null;
            }
            if (found !== null) {
                // 元のカードが盤面にある。枚数は元の置き場所のものを減らす
                if (found.stock === area.prep && (found.card.attachedTo === undefined || found.card.attachedTo === null)) {
                    this.bumpStats(playerId, { prepCount: -1 });
                } else if (found.stock === area.acquired) {
                    this.bumpStats(playerId, { acquiredCount: -1 });
                }
                if (shownIds.has(entry.id)) {
                    moves.push(stock.addCard(card));
                    const element = stock.getCardElement(card);
                    if (element !== null && element !== undefined) {
                        this.applyCardFlags(card, element);
                    }
                } else {
                    moves.push(found.stock.removeCard(found.card, { slideTo: area.dockWrap }));
                }
            } else {
                if (from === 'deck' || from === 'deckTop') {
                    this.bumpStats(playerId, { deckCount: -1 });
                }
                if (shownIds.has(entry.id)) {
                    moves.push(stock.addCard(card, { fromElement: this.dockFromElement(playerId, from) }));
                }
            }
        }
        await Promise.all(moves);
        this.renderDock(playerId);
        this.refreshFaceNumbers(playerId);
        this.refreshStats(playerId);
    }

    /**
     * 整備場のカードの向きを変える（dockTurned。reason = effect は効果、return は帰還での縦向き）。整備した順は変わらない。
     *
     * @param {{ player_id: number, cards: { id: number, sideways: boolean }[], reason?: string }} args
     */
    async notif_dockTurned(args) {
        await this.turnDockCards(int(args.player_id), args.cards.map((c) => ({ id: int(c.id), sideways: c.sideways === true })));
    }

    /**
     * 帰還で横向きが縦向きになる（dockUprighted。021 §13-3 が dockTurned にまとめてもよいとした通知。来たときのために受ける）。
     *
     * @param {{ player_id: number, ids: number[] }} args
     */
    async notif_dockUprighted(args) {
        await this.turnDockCards(int(args.player_id), args.ids.map((id) => ({ id: int(id), sideways: false })));
    }

    /**
     * @param {number} playerId
     * @param {{ id: number, sideways: boolean }[]} changes
     */
    async turnDockCards(playerId, changes) {
        const entries = this.dockEntries[playerId];
        if (entries === undefined) {
            return;
        }
        for (const change of changes) {
            const entry = entries.find((e) => e.id === change.id);
            if (entry !== undefined) {
                entry.sideways = change.sideways;
            }
        }
        this.renderDock(playerId);
        if (this.animationsOn()) {
            await new Promise((resolve) => setTimeout(resolve, DOCK_TURN_MS));
        }
    }

    /**
     * 整備場から動かした（dockMoved）。to = deckTop: 山札の上へ。deckBottom: 山札の下へ（山札へ飛ぶ動きは同じ）。rig: 準備場の最後尾（最前面）へ。rowSwap: 探査列のカードと入れ替わる
     * （探査列のカードが整備場の順と向きを受け継ぐ。A134）。
     *
     * @param {{ player_id: number, card: { id: number, cardNo: number, art: number }, to: string, swapped?: { card: { id: number, cardNo: number, art: number }, slot: number } | null }} args
     */
    async notif_dockMoved(args) {
        const playerId = int(args.player_id);
        const area = this.areas[playerId];
        const stock = area?.dock;
        const entries = this.dockEntries[playerId];
        if (area === undefined || stock === undefined || area.dockWrap === undefined || entries === undefined) {
            return;
        }
        const id = int(args.card.id);
        const index = entries.findIndex((entry) => entry.id === id);
        const old = index >= 0 ? entries.splice(index, 1)[0] : undefined;
        const found = this.locate(id);
        const onScreen = found !== null && found.stock === stock ? found : null;
        /** @type {Promise<unknown>[]} */
        const moves = [];
        if (args.to === 'deckTop' || args.to === 'deckBottom') {
            this.bumpStats(playerId, { deckCount: 1 });
            if (onScreen !== null) {
                moves.push(stock.removeCard(onScreen.card, { slideTo: area.deck.getElement() }));
            }
        } else if (args.to === 'rig') {
            const top = Math.max(0, ...area.prep.getCards().map((/** @type {MjCard} */ c) => Math.floor((c.stack ?? 0) / STACK_STEP)));
            const card = this.toCard(args.card, { stack: (top + 1) * STACK_STEP });
            this.bumpStats(playerId, { prepCount: 1 });
            moves.push(area.prep.addCard(card, onScreen !== null ? { index: 0 } : { index: 0, fromElement: this.visibleElement(area.dockWrap) }));
            const element = area.prep.getCardElement(card);
            if (element !== null && element !== undefined) {
                this.applyCardFlags(card, element);
            }
        } else if (args.to === 'rowSwap' && args.swapped !== null && args.swapped !== undefined) {
            const swapped = args.swapped;
            const rowId = int(swapped.card.id);
            const rowCard = this.cardInfo[int(swapped.card.cardNo)];
            const rowStock = this.rowStocks[int(rowCard?.cost ?? 0)];
            const rowFound = this.locate(rowId);
            if (old !== undefined) {
                // 探査列のカードは、整備場のカードの順と向きをそのまま受け継ぐ
                entries.push({ id: rowId, cardNo: int(swapped.card.cardNo), art: int(swapped.card.art), sideways: old.sideways, order: old.order });
                entries.sort((a, b) => a.order - b.order);
            }
            if (rowStock !== undefined) {
                const toRow = this.toCard(args.card, { slot: int(swapped.slot) });
                moves.push(rowStock.addCard(toRow, onScreen !== null ? {} : { fromElement: this.visibleElement(area.dockWrap) }));
                const toRowElement = rowStock.getCardElement(toRow);
                if (toRowElement !== null && toRowElement !== undefined) {
                    this.applyCardFlags(toRow, toRowElement);
                }
            }
            const newEntry = entries.find((entry) => entry.id === rowId);
            if (newEntry !== undefined && rowFound !== null) {
                if (this.shownDockEntries(playerId).some((entry) => entry.id === rowId)) {
                    const toDock = this.dockCardOf(newEntry, playerId);
                    moves.push(stock.addCard(toDock));
                    const toDockElement = stock.getCardElement(toDock);
                    if (toDockElement !== null && toDockElement !== undefined) {
                        this.applyCardFlags(toDock, toDockElement);
                    }
                } else {
                    moves.push(rowFound.stock.removeCard(rowFound.card, { slideTo: area.dockWrap }));
                }
            }
        }
        await Promise.all(moves);
        this.renderDock(playerId);
        this.refreshFaceNumbers(playerId);
        this.refreshStats(playerId);
    }

    /**
     * 除外場から外れた（cardLeftVoid。A133 などで除外場のカードを整備したとき。続く cardDocked が整備場へ動かす）。
     *
     * @param {{ card_ids: number[] }} args
     */
    async notif_cardLeftVoid(args) {
        const ids = new Set((args.card_ids ?? []).map(int));
        this.voidCards = this.voidCards.filter((card) => !ids.has(card.id));
        this.renderVoid();
    }

    // ---- 面の数字（019 §6.2・§9.1。023 §5.2） ----------------------------------------

    /**
     * 準備場のカードの現在の値（rigCards。効果の適用後）を控える。
     *
     * @param {number} playerId
     * @param {{ id: number, power: number, fame: number }[] | undefined} rigCards そのプレイヤーの準備場の全カード。前に控えたカードで、もう載っていないもの（獲得・山札へ戻った）は捨てる
     */
    storeRigCards(playerId, rigCards) {
        if (!Array.isArray(rigCards)) {
            return;
        }
        for (const id of this.rigIdsByPlayer.get(playerId) ?? []) {
            this.rigValues.delete(id);
        }
        this.rigIdsByPlayer.set(playerId, rigCards.map((entry) => int(entry.id)));
        for (const entry of rigCards) {
            this.rigValues.set(int(entry.id), { power: int(entry.power), fame: int(entry.fame) });
        }
    }

    /**
     * 準備場のカードの面の数字を、rigCards の最新の値に合わせる（本体の名声との比較に、付加カードの印字の名声を足す）。
     *
     * @param {number} playerId
     */
    refreshFaceNumbers(playerId) {
        const stock = this.areas[playerId]?.prep;
        if (stock === undefined) {
            return;
        }
        /** @type {MjCard[]} */
        const cards = stock.getCards();
        this.refreshAttachedGroups(stock);
        for (const card of cards) {
            const div = stock.getCardElement(card);
            if (div === undefined || div === null) {
                continue;
            }
            const attachedFame = cards
                .filter((c) => c.attachedTo !== undefined && c.attachedTo !== null && int(c.attachedTo) === int(card.id))
                .reduce((sum, c) => sum + int(this.cardInfo[c.cardNo]?.fame ?? 0), 0);
            this.renderFaceNumbers(div, card, attachedFame);
        }
    }

    /**
     * 準備場の付加カードに、何枚目か（付けた順 = stock の並び順。`data-mj-att`）と、本体ごとの枚数（1 枚目だけ `--mj-att-n`。破線の枠の高さ）を付ける（024 §6.3）。
     * 2 枚目以降は 1 つ前の付加カードの下に送りずつ下がり、枠は本体とすべての付加カードを囲む。
     *
     * @param {any} stock 準備場の LineStock
     */
    refreshAttachedGroups(stock) {
        /** @type {Map<number, HTMLElement[]>} */
        const groups = new Map();
        for (const card of /** @type {MjCard[]} */ (stock.getCards())) {
            const div = stock.getCardElement(card);
            if (div === undefined || div === null) {
                continue;
            }
            if (card.attachedTo === undefined || card.attachedTo === null) {
                delete div.dataset.mjAtt;
                div.style.removeProperty('--mj-att-n');
                continue;
            }
            const group = groups.get(int(card.attachedTo)) ?? [];
            group.push(div);
            groups.set(int(card.attachedTo), group);
        }
        for (const group of groups.values()) {
            group.forEach((div, i) => {
                div.dataset.mjAtt = String(i + 1);
                if (i === 0) {
                    div.style.setProperty('--mj-att-n', String(group.length));
                } else {
                    div.style.removeProperty('--mj-att-n');
                }
            });
        }
    }

    // ---- 拡大表示（009 §9.5） ---------------------------------------------

    /**
     * カードの名前（訳済み）。UI の文の `${card}` に入れる。cardInfo に無ければ空文字。
     *
     * @param {number} typeId
     * @returns {string}
     */
    cardNameOf(typeId) {
        return String(this.cardInfo[typeId]?.name ?? '');
    }

    /**
     * 盤面のカードの読み上げ用の名前: 「カード名。効果の文（アイコンは用語にした文字）」。長いときは先頭 200 文字まで（019 §4.8）。
     *
     * @param {any} info cardInfo の 1 件
     * @returns {string}
     */
    cardAriaLabel(info) {
        const effects = info.effects.map((/** @type {{ text: string }} */ effect) => plainEffectText(effect.text)).join(' ');
        const label = effects === '' ? info.name : `${info.name}. ${effects}`;
        return label.length > 200 ? `${label.slice(0, 200)}…` : label;
    }

    // ---- カード面の文字の層（019 §4・§6.1） ------------------------------------

    /**
     * 文字の層に使う、カードの文字（翻訳済み）。フレーバーは初期カードだけ絵柄ごと。所属名は、シンボルが 1 つのカードだけ（151 は 5 つで無し）。
     *
     * @param {any} info cardInfo の 1 件
     * @param {number} art 絵柄番号（1 から。無いカードは 0）
     * @returns {{ name: string, effects: string[], flavor: string, aff: { text: string, color: string } | null, words: { text: string, x: number, y: number, size: number }[] }}
     */
    faceTexts(info, art) {
        const flavor = Array.isArray(info.flavor) ? info.flavor[Math.max(0, art - 1)] : info.flavor;
        const aff = info.symbols.length === 1 ? faceAffLabels()[info.symbols[0]] : undefined;
        const wordLabels = faceWordLabels();
        return {
            name: String(info.name),
            effects: info.effects.map((/** @type {{ text: string }} */ effect) => effect.text),
            flavor: typeof flavor === 'string' ? flavor : '',
            aff: aff === undefined ? null : { text: aff.label, color: aff.color },
            // Barlow には ≧ ≦ の字が無いので、見た目の近い ≥ ≤ で出す
            words: (info.words ?? []).map((/** @type {{ text: string, x: number, y: number, size: number }} */ w) => ({
                text: (wordLabels[w.text] ?? w.text).replace('≧', '≥').replace('≦', '≤'), x: w.x, y: w.y, size: w.size,
            })),
        };
    }

    /** 書体の読み込み状態（収まりのキャッシュのキーの一部。読み込みの前後で字幅が変わる） */
    faceFontState() {
        try {
            return FACE_FONT_CHECKS.map((font) => (document.fonts.check(font) ? '1' : '0')).join('');
        } catch {
            return 'x';
        }
    }

    /** 収まりを測る画面外の入れ物（`s = 1` の設計寸法。019 §4.5） */
    faceStage() {
        if (this.faceStageEl === null || !this.faceStageEl.isConnected) {
            const stage = document.createElement('div');
            stage.className = 'mj-ftl mj-ftl-stage';
            stage.setAttribute('aria-hidden', 'true');
            document.body.appendChild(stage);
            this.faceStageEl = stage;
        }
        return this.faceStageEl;
    }

    /**
     * 文字の層が枠に収まる縮め方 `{ f, clipped }` を、層ごとに測る（019 §4.5）。結果は「カード・絵柄・言語・書体の状態」ごとに 1 回だけ測ってキャッシュする。
     * 縮める段階を大きい方から試し、枠に収まる最初の段階で止める。最小でも収まらないときは、その段階で `clipped`（効果文は切る行数 `lines` も返す）。
     *
     * @param {any} info cardInfo の 1 件
     * @param {number} art
     * @returns {Record<string, { f: number, clipped: boolean, lines?: number }>} name・fx1・fx2・flavor・aff のうち、あるものだけ
     */
    fitFaceText(info, art) {
        const lang = document.documentElement.lang;
        const key = `${info.cardNo}|${art}|${lang}|${this.faceFontState()}`;
        const cached = this.faceFit.get(key);
        if (cached !== undefined) {
            return cached;
        }
        const texts = this.faceTexts(info, art);
        const stage = this.faceStage();
        const L = FACE_LAYOUT;
        const pad = L.styles.text.padding_y_px;
        /** @type {Record<string, { f: number, clipped: boolean, lines?: number }>} */
        const result = {};
        /**
         * @param {'name' | 'fx1' | 'fx2' | 'flavor' | 'aff'} kind
         * @param {{ text?: string, html?: string, affColor?: string }} content
         * @param {number[]} steps
         */
        const measure = (kind, content, steps) => {
            const isFx = kind === 'fx1' || kind === 'fx2';
            const rect = kind === 'fx2' ? L.text2 : L.text1;
            for (const f of steps) {
                const el = faceLayerEl(kind, content, f, undefined, lang);
                stage.appendChild(el);
                const inner = /** @type {HTMLElement} */ (el.firstElementChild);
                const fits = isFx ? inner.offsetHeight <= rect.h - pad * 2 + 0.5 : inner.scrollWidth <= inner.clientWidth + 0.5;
                el.remove();
                if (fits) {
                    result[kind] = { f, clipped: false };
                    return;
                }
            }
            const f = steps[steps.length - 1];
            result[kind] = { f, clipped: true };
            if (isFx) {
                const lineHeight = L.styles.text.size_px * f * L.styles.text.line_height_em;
                result[kind].lines = Math.max(1, Math.floor((rect.h - pad * 2) / lineHeight));
            }
        };
        measure('name', { text: texts.name }, FACE_FIT_STEPS.name);
        texts.effects.slice(0, 2).forEach((text, i) => measure(i === 0 ? 'fx1' : 'fx2', { html: effectTextHtml(text) }, FACE_FIT_STEPS.fx));
        if (texts.flavor !== '') {
            measure('flavor', { text: texts.flavor }, FACE_FIT_STEPS.flavor);
        }
        if (texts.aff !== null) {
            measure('aff', { text: texts.aff.text, affColor: texts.aff.color }, FACE_FIT_STEPS.aff);
        }
        this.faceFit.set(key, result);
        return result;
    }

    /**
     * カードの面に、翻訳できる文字の層を重ねる（019 §4.7・§6.1）。拡大表示では、面の幅から決まる規則で、画面上の字の大きさが下限（FACE_TEXT_MIN）以上の層だけ作る。
     * 作らない層・切れた層は戻り値の omitted・clipped に入り、全文は拡大表示の下の欄に出す（§7.2）。層が 1 つも無いときは要素を作らない。
     * 結果は面の属性 `data-mj-fit`・`data-mj-layers`・`data-mj-omitted`・`data-mj-clipped` にも残す（preview:check が読む）。
     *
     * @param {HTMLElement} faceEl 面（拡大表示では #mj-zoom-img。position: relative・overflow: hidden）
     * @param {any} info cardInfo の 1 件
     * @param {number} art 絵柄番号
     * @param {number} width 面の幅（px）。`--mj-s` = 幅 ÷ 756
     * @returns {{ layers: string[], omitted: string[], clipped: string[] }}
     */
    renderFaceText(faceEl, info, art, width) {
        faceEl.querySelector(':scope > .mj-ftl')?.remove();
        for (const name of ['mjFit', 'mjLayers', 'mjOmitted', 'mjClipped']) {
            delete faceEl.dataset[name];
        }
        /** @type {{ layers: string[], omitted: string[], clipped: string[] }} */
        const result = { layers: [], omitted: [], clipped: [] };
        const s = width / FACE_DESIGN.w;
        const fit = this.fitFaceText(info, art);
        const texts = this.faceTexts(info, art);
        const L = FACE_LAYOUT;
        const lang = document.documentElement.lang;
        /** @type {{ kind: 'name' | 'fx1' | 'fx2' | 'flavor' | 'aff' | 'word', key: string, size: number, min: number, content: { text?: string, html?: string, affColor?: string, size?: number, x?: number, y?: number } }[]} */
        const specs = [{ kind: 'name', key: 'name', size: L.styles.name.size_px, min: FACE_TEXT_MIN.name, content: { text: texts.name } }];
        texts.effects.forEach((text, i) => {
            if (i < 2) {
                specs.push({ kind: i === 0 ? 'fx1' : 'fx2', key: i === 0 ? 'fx1' : 'fx2', size: L.styles.text.size_px, min: FACE_TEXT_MIN.fx, content: { html: effectTextHtml(text) } });
            } else {
                result.omitted.push(`fx${i + 1}`); // 効果の段は 2 つまで（STANDARD に 3 つ以上のカードは無い）。全文は下の欄に出す
            }
        });
        if (texts.flavor !== '') {
            specs.push({ kind: 'flavor', key: 'flavor', size: L.styles.flavor.size_px, min: FACE_TEXT_MIN.flavor, content: { text: texts.flavor } });
        }
        if (texts.aff !== null) {
            specs.push({ kind: 'aff', key: 'aff', size: L.aff.size_px, min: FACE_TEXT_MIN.aff, content: { text: texts.aff.text, affColor: texts.aff.color } });
        }
        texts.words.forEach((word, i) => {
            specs.push({ kind: 'word', key: `word${i + 1}`, size: word.size, min: FACE_TEXT_MIN.word, content: { text: word.text, x: word.x, y: word.y, size: word.size } });
        });

        const layer = document.createElement('div');
        layer.className = 'mj-ftl';
        if (lang !== '') {
            layer.lang = lang;
        }
        const fits = [];
        for (const spec of specs) {
            const measured = fit[spec.key];
            const f = measured?.f ?? 1;
            if (spec.size * f * s < spec.min - 1e-6) {
                result.omitted.push(spec.key);
                continue;
            }
            layer.appendChild(faceLayerEl(spec.kind, spec.content, f, measured?.clipped === true ? measured.lines : undefined, lang));
            result.layers.push(spec.key);
            fits.push(`${spec.key}=${f}`);
            if (measured?.clipped === true) {
                result.clipped.push(spec.key);
            }
        }
        if (result.layers.length > 0) {
            faceEl.style.setProperty('--mj-s', String(Number(s.toFixed(5))));
            faceEl.appendChild(layer);
            faceEl.dataset.mjFit = fits.join(',');
            faceEl.dataset.mjLayers = result.layers.join(' ');
        }
        faceEl.dataset.mjOmitted = result.omitted.join(' ');
        faceEl.dataset.mjClipped = result.clipped.join(' ');
        return result;
    }

    /**
     * 拡大表示の下の欄（019 §7.2）。凡例の行（発動条件のアイコンと名前・優先度。常に）、状態の説明、「Tap the card to select it」、
     * 文字の層にしなかった（または切れた）文字の全文。名前・数字・所属のアイコンの行は出さない（画像にある）。
     *
     * @param {any} info cardInfo の 1 件
     * @param {number} art
     * @param {{ omitted: string[], clipped: string[] }} faces 文字の層の結果
     * @param {HTMLElement} cardEl
     * @param {boolean} tapHint
     * @returns {string} HTML
     */
    zoomExtraHtml(info, art, faces, cardEl, tapHint) {
        const texts = this.faceTexts(info, art);
        const need = new Set([...faces.omitted, ...faces.clipped]);
        const full = [];
        if (need.has('name')) {
            full.push(`<p class="mj-tip-full mj-tip-full-name">${escapeHtml(texts.name)}</p>`);
        }
        texts.effects.forEach((text, i) => {
            if (need.has(`fx${i + 1}`)) {
                full.push(`<p class="mj-tip-effect mj-tip-full">${effectTextHtml(text)}</p>`);
            }
        });
        if (need.has('flavor') && texts.flavor !== '') {
            full.push(`<p class="mj-tip-effect mj-tip-full mj-tip-full-flavor">${escapeHtml(texts.flavor)}</p>`);
        }
        const legend = info.effects.map((/** @type {{ trigger: string, priority: number, dockedInner?: string | null }} */ effect) => {
            const parts = triggerLegendParts(effect);
            const icons = parts.icons.map((icon) => `${faceIconHtml(icon.token, icon.label)} `).join('');
            return `<p class="mj-tip-effect mj-tip-legend">${icons}<span>${escapeHtml(parts.label)} · ${escapeHtml(fmt(_('Priority ${n}'), { n: effect.priority }))}</span></p>`;
        });
        return full.join('') + legend.join('') + this.zoomStateHtml(cardEl, info)
            + (tapHint ? `<p class="mj-tip-effect">${escapeHtml(_('Tap the card to select it'))}</p>` : '');
    }

    setupZoom() {
        const board = /** @type {HTMLElement} */ (document.getElementById('mj-board'));
        const modals = [this.drawPileModal, this.voidModal, this.dockModal].flatMap((m) => (m === null ? [] : [m]));
        const cardOf = (/** @type {EventTarget | null} */ target) => {
            const found = target instanceof Element ? target.closest('.mj-card') : null;
            return found instanceof HTMLElement && found.dataset.mjKey !== undefined ? found : null;
        };
        // 山札の一覧（body 直下）の中のカードも、盤面と同じ操作で拡大する
        for (const target of [board, ...modals]) {
            target.addEventListener('pointerover', (event) => {
                this.lastPointerType = event.pointerType;
                const cardEl = cardOf(event.target);
                if (event.pointerType === 'mouse' && cardEl !== null) {
                    this.scheduleZoom(cardEl, 400);
                }
            });
            target.addEventListener('pointerout', (event) => {
                if (event.pointerType === 'mouse') {
                    this.hideZoom();
                }
            });
            target.addEventListener('pointerdown', (event) => {
                this.lastPointerType = event.pointerType;
                const cardEl = cardOf(event.target);
                if (event.pointerType !== 'mouse' && cardEl !== null) {
                    this.scheduleZoom(cardEl, 500, true); // 長押し。指が離れるまでが「長押し中」
                }
            });
            for (const type of ['pointerup', 'pointercancel', 'pointermove']) {
                target.addEventListener(type, () => {
                    if (this.lastPointerType !== 'mouse' && !this.zoomOpen) {
                        this.cancelZoomTimer();
                    }
                });
            }
        }
        // タッチ: 選択できないカードはタップでも開く。開いている間は、どこをタップしても閉じる（下の要素には通さない。014 §2.3）
        // 選べるカードの拡大は、拡大をタップするとそのカードを選ぶ
        document.addEventListener('click', (event) => {
            if (this.zoomSwallowClick) {
                // 長押しで拡大を開いた指を離したときの click は、閉じずに消費する
                this.zoomSwallowClick = false;
                event.preventDefault();
                event.stopPropagation();
                return;
            }
            if (this.zoomOpen) {
                const target = this.zoomCard;
                const onZoom = event.target instanceof Element && event.target.closest('#mj-zoom') !== null;
                this.hideZoom();
                if (this.lastPointerType === 'mouse') {
                    return; // マウスのクリックは、盤面の操作としてそのまま通す
                }
                event.preventDefault();
                event.stopPropagation();
                // もう選んであるカード（押した時点の状態）は、拡大を押しても閉じるだけにして、選択を変えない（014 §2.3 の 8）
                if (onZoom && target !== null && target.isConnected && this.isSelectableCard(target) && !this.isSelectedCard(target)) {
                    target.click();
                }
                return;
            }
            const cardEl = cardOf(event.target);
            if (this.lastPointerType !== 'mouse' && cardEl !== null && !this.isSelectableCard(cardEl)) {
                this.showZoom(cardEl);
            }
        }, true);
        // 長押しの指がまだ離れていないことの印。離れた直後の click を 1 回だけ消費する
        document.addEventListener('pointerdown', () => {
            this.zoomSwallowClick = false;
        }, true);
        for (const type of ['pointerup', 'pointercancel']) {
            document.addEventListener(type, () => {
                if (this.zoomHeld) {
                    this.zoomHeld = false;
                    this.zoomSwallowClick = true;
                }
            }, true);
        }
        // 開いている間にスクロール・回転・リサイズしたら閉じる（拡大表示は fixed でカードから離れてしまう）。拡大表示の中のスクロールは除く
        document.addEventListener('scroll', (event) => {
            if (this.zoomOpen && !(event.target instanceof Element && event.target.closest('#mj-zoom') !== null)) {
                this.hideZoom();
            }
        }, true);
        for (const type of ['resize', 'orientationchange']) {
            window.addEventListener(type, () => this.hideZoom());
        }
        // タッチの長押しでブラウザのメニュー・文字選択を出さない（マウスの右クリックは妨げない）
        document.addEventListener('contextmenu', (event) => {
            if (this.lastPointerType !== 'mouse' && cardOf(event.target) !== null) {
                event.preventDefault();
            }
        }, true);

        // 拡大用シートの先読みは、初期表示が終わってからアイドル時間に行う
        const preload = () => {
            for (const sheet of activeZoomSheets()) {
                const image = new Image();
                image.onload = () => {
                    this.zoomReady[sheet.file] = true;
                };
                image.src = this.bga.images.getImgUrl(sheet.file);
            }
        };
        if (typeof requestIdleCallback === 'function') {
            requestIdleCallback(preload);
        } else {
            setTimeout(preload, 2000);
        }
    }

    /**
     * @param {HTMLElement} cardEl
     * @param {number} delay ミリ秒
     * @param {boolean} [held] 長押し（開いた時点で指がまだ離れていない）
     */
    scheduleZoom(cardEl, delay, held = false) {
        this.cancelZoomTimer();
        this.zoomTimer = setTimeout(() => {
            this.showZoom(cardEl);
            this.zoomHeld = held && this.zoomOpen;
        }, delay);
    }

    cancelZoomTimer() {
        if (this.zoomTimer !== null) {
            clearTimeout(this.zoomTimer);
            this.zoomTimer = null;
        }
    }

    /**
     * 選べるカードか。bga-cards は選べる状態のクラスをカード本体でなく面（.bga-cards_card-side）に付けるので、子孫も見る（014 §2.3）。
     *
     * @param {HTMLElement} cardEl
     * @returns {boolean}
     */
    isSelectableCard(cardEl) {
        const selector = '.mj-selectable, .mj-selected';
        return cardEl.matches(selector) || cardEl.querySelector(selector) !== null;
    }

    /**
     * もう選んであるカードか（`.mj-selected`。面に付くので子孫も見る）。
     *
     * @param {HTMLElement} cardEl
     * @returns {boolean}
     */
    isSelectedCard(cardEl) {
        return cardEl.matches('.mj-selected') || cardEl.querySelector('.mj-selected') !== null;
    }

    /**
     * 拡大表示に足す、カードの状態の説明（014 §3）。
     *
     * @param {HTMLElement} cardEl
     * @param {any} [info] cardInfo の 1 件（ABYSS の帰還整備の印を出すのに使う）
     * @returns {string} HTML
     */
    zoomStateHtml(cardEl, info) {
        const lines = [];
        if (cardEl.classList.contains('mj-locked')) {
            lines.push(_('Locked by ${card}: other players cannot gain this card').replace('${card}', this.cardNameOf(CARD_TYPE_ID.laserSight)));
        }
        if (cardEl.classList.contains('mj-in-dock')) {
            // 整備場の向き（準備失敗の横向き Bust とは別の状態。022 §4-9・§9-2）
            lines.push(this.dockStateText(int(cardEl.dataset.mjDockOf ?? 0), cardEl.classList.contains('mj-sideways')));
        } else if (cardEl.classList.contains('mj-sideways')) {
            lines.push(_('Bust: its Power and effects are ignored'));
        }
        if (cardEl.classList.contains('mj-has-attached')) {
            lines.push(_('The attached card is placed beside this card: its Power, effects and symbols are added to this card'));
        }
        let html = lines.map((line) => `<p class="mj-tip-effect mj-tip-state">${escapeHtml(line)}</p>`).join('');
        // 帰還整備の印（カードの属性。画像の左下の緑のバッジの意味を文字で教える。022 §3-5・§9-2。ABYSS の卓の cardInfo だけが持つ）
        if (info?.returnDock === true) {
            const label = _('Return Dock: moves to your dock at the start of the Return phase');
            html += `<p class="mj-tip-effect mj-tip-state mj-tip-state-icon">${faceIconHtml('ReturnDock', triggerLabels()['return-dock']?.label ?? 'Return Dock')} <span>${escapeHtml(label)}</span></p>`;
        }
        return html;
    }

    /**
     * @param {HTMLElement} cardEl
     */
    showZoom(cardEl) {
        this.cancelZoomTimer();
        const key = cardEl.dataset.mjKey;
        const face = Number(cardEl.dataset.mjFace);
        const zoom = document.getElementById('mj-zoom');
        const image = document.getElementById('mj-zoom-img');
        const text = document.getElementById('mj-zoom-text');
        if (key === undefined || zoom === null || image === null || text === null) {
            return;
        }
        // 拡大用シートの読み込みが終わっていなければ、読み込まれるまで絵が空のまま出る（盤面の面は別のシートなので代用しない）
        const cell = zoomFaceCell(face);
        image.style.backgroundImage = `url(${this.bga.images.getImgUrl(cell.file)})`;
        image.style.setProperty('--mj-cols', String(cell.cols));
        image.style.setProperty('--mj-rows', String(cell.rows));
        image.style.setProperty('--mj-col', String(cell.col));
        image.style.setProperty('--mj-row', String(cell.row));
        const touch = this.lastPointerType !== 'mouse';
        const selectable = this.isSelectableCard(cardEl);
        this.zoomCard = selectable ? cardEl : null;
        this.zoomPointer = touch ? 'touch' : 'mouse';
        const info = this.cardInfo[int(key)];
        const art = info === undefined || typeof info.face !== 'number' ? 0 : Math.max(1, face - info.face + 1);
        zoom.setAttribute('aria-label', info === undefined ? _('Card') : String(info.name));
        /** 文字の層と下の欄を、画像の幅 zw で作る（layoutZoom が幅を決めながら呼ぶ） */
        const render = (/** @type {number} */ zw) => {
            if (info === undefined) {
                image.querySelector(':scope > .mj-ftl')?.remove();
                text.innerHTML = '';
                return;
            }
            const faces = this.renderFaceText(image, info, art, zw);
            text.innerHTML = this.zoomExtraHtml(info, art, faces, cardEl, selectable && touch && !this.isSelectedCard(cardEl));
        };

        // 上部のステータスバー（[Explore] などのボタン）を隠さない
        const bar = document.getElementById('page-title');
        const barBottom = bar === null ? 0 : Math.max(0, bar.getBoundingClientRect().bottom);
        const minTop = Math.max(ZOOM_GAP, barBottom + ZOOM_GAP);
        // 見えている範囲（window.innerHeight）から、拡大表示の高さの上限を決める。
        // CSS の 100vh は iOS でツールバーを引いた高さより大きく、下が画面外に切れるため使わない
        const viewWidth = Math.min(window.innerWidth, document.documentElement.clientWidth || window.innerWidth);
        const available = Math.max(0, window.innerHeight - minTop - ZOOM_GAP);
        // 横向きのカードは、回転した面の見た目の範囲（箱より横に広い）を基準にして、ホバーしたカードに重ならないようにする（022 I-70）
        const rotated = cardEl.classList.contains('mj-sideways') ? cardEl.querySelector(':scope > .bga-cards_card-sides') : null;
        const rect = (rotated ?? cardEl).getBoundingClientRect();

        // 測るために画面の外で出す
        zoom.dataset.mjPointer = this.zoomPointer;
        zoom.style.setProperty('--mj-avail', `${available}px`);
        zoom.style.visibility = 'hidden';
        zoom.style.left = '-9999px';
        zoom.style.top = '0px';
        zoom.hidden = false;
        zoom.setAttribute('aria-hidden', 'false');

        // 横の位置: マウスはホバーしたカードの右（足りなければ左）。入らなければ空きの広い側で幅を縮める
        let size = this.layoutZoom(zoom, image, text, viewWidth - ZOOM_GAP * 2, available, viewWidth, render);
        /** @type {'right' | 'left' | 'center' | 'above' | 'below'} */
        let place = 'center';
        if (!touch) {
            const spaceRight = viewWidth - ZOOM_GAP - (rect.right + ZOOM_GAP);
            const spaceLeft = rect.left - ZOOM_GAP - ZOOM_GAP;
            if (size.width <= spaceRight) {
                place = 'right';
            } else if (size.width <= spaceLeft) {
                place = 'left';
            } else if (Math.max(spaceRight, spaceLeft) >= ZOOM_MIN_WIDTH) {
                place = spaceRight >= spaceLeft ? 'right' : 'left';
                size = this.layoutZoom(zoom, image, text, Math.max(spaceRight, spaceLeft), available, viewWidth, render);
            } else {
                place = rect.top - minTop >= window.innerHeight - ZOOM_GAP - rect.bottom ? 'above' : 'below';
            }
        }
        let left = Math.min(Math.max(ZOOM_GAP, rect.left + rect.width / 2 - size.width / 2), viewWidth - size.width - ZOOM_GAP);
        if (place === 'right') {
            left = rect.right + ZOOM_GAP;
        } else if (place === 'left') {
            left = rect.left - ZOOM_GAP - size.width;
        }
        let top = rect.top + rect.height / 2 - size.height / 2;
        if (place === 'above') {
            top = rect.top - ZOOM_GAP - size.height;
        } else if (place === 'below') {
            top = rect.bottom + ZOOM_GAP;
        }
        top = Math.min(Math.max(minTop, top), Math.max(minTop, window.innerHeight - size.height - ZOOM_GAP));
        zoom.style.left = `${left}px`;
        zoom.style.top = `${top}px`;
        zoom.style.visibility = '';
        this.zoomOpen = true;
    }

    /**
     * 拡大表示の寸法を決める（019 §7.1。014 §2.2 の置き換え）。縦並び（画像の下に欄）だけ。画像の幅 zw を先に決める:
     * zw = min(360, 画面の幅 × 0.9, (使える高さ − 下の欄の高さ) / 1.3975)。下の欄は画像と同じ幅で、zw で出る文字の層が変わると高さも変わるので、数回やり直す。
     * 画面の外に置いた状態で呼ぶ。
     *
     * @param {HTMLElement} zoom
     * @param {HTMLElement} image
     * @param {HTMLElement} text 下の欄
     * @param {number} maxWidth 拡大表示の幅の上限
     * @param {number} available 使える高さ
     * @param {number} viewWidth
     * @param {(zw: number) => void} render 文字の層と下の欄の中身を、画像の幅 zw で作る
     * @returns {{ width: number, height: number }}
     */
    layoutZoom(zoom, image, text, maxWidth, available, viewWidth, render) {
        zoom.style.maxHeight = 'none';
        text.classList.remove('mj-zoom-text-scroll');
        text.style.maxHeight = '';
        const cap = Math.min(ZOOM_MAX_WIDTH, viewWidth * 0.9, maxWidth);
        /** @param {number} width 画像の幅 */
        const apply = (width) => {
            zoom.style.setProperty('--mj-zw', `${width}px`);
            zoom.style.width = `${width}px`;
            text.style.width = `${width}px`;
            render(width);
            return text.offsetHeight;
        };
        let zw = cap;
        let textHeight = apply(zw);
        for (let i = 0; i < 4; i++) {
            const next = Math.min(cap, Math.max(ZOOM_MIN_IMAGE_WIDTH, (available - textHeight) / ZOOM_CARD_RATIO));
            if (Math.abs(next - zw) < 1) {
                break;
            }
            zw = next;
            textHeight = apply(zw);
        }
        if (zw * ZOOM_CARD_RATIO + textHeight > available + 1) {
            // 下の欄が高く、やり直しでは収束しなかった（文字の層が省かれて欄が伸びたなど）。画像を縮めて、もう一度測る
            zw = Math.min(cap, Math.max(ZOOM_MIN_IMAGE_WIDTH, Math.min(zw, (available - textHeight) / ZOOM_CARD_RATIO)));
            textHeight = apply(zw);
        }
        const imageHeight = zw * ZOOM_CARD_RATIO;
        if (imageHeight + textHeight > available + 1) {
            // 低い画面: 下の欄だけ縦にスクロールできるようにする（タッチ）。マウスは欄を小さくして収める（CSS）
            const room = Math.max(0, available - imageHeight);
            text.classList.add('mj-zoom-text-scroll');
            text.style.maxHeight = `${room}px`;
            textHeight = room;
        }
        zoom.style.maxHeight = '';
        return { width: zw, height: imageHeight + textHeight };
    }

    hideZoom() {
        this.cancelZoomTimer();
        const zoom = document.getElementById('mj-zoom');
        if (zoom !== null) {
            zoom.hidden = true;
            zoom.setAttribute('aria-hidden', 'true');
        }
        this.zoomOpen = false;
        this.zoomHeld = false;
        this.zoomCard = null;
    }

    // ---- 解決の選択の部品（状態 31〜35。010 §6） ----

    /**
     * 探査場の列のカードを 1 枚選べるようにする（008 のコピー元、007 のロック、036 の入れ替え先）。
     *
     * @param {number[]} ids 選べるカードの ID
     * @param {(id: number | null) => void} onChange 選択が変わったとき（外したら null）
     */
    enableRowSelection(ids, onChange) {
        const selectable = new Set(ids);
        const stocks = COSTS.map((cost) => this.rowStocks[cost]);
        // Unknown が選べるときだけ、Unknown の置き場も同じ選択に加える（効果による獲得。Q559。ほかの選択では触らない）
        const unknown = this.unknownStock;
        if (unknown !== null && unknown.getCards().some((/** @type {MjCard} */ c) => selectable.has(int(c.id)))) {
            stocks.push(unknown);
        }
        for (const stock of stocks) {
            stock.setSelectionMode('single', stock.getCards().filter((/** @type {MjCard} */ c) => selectable.has(int(c.id))));
            stock.onSelectionChange = (/** @type {MjCard[]} */ selection) => {
                if (selection.length > 0) {
                    for (const other of stocks) {
                        if (other !== stock) {
                            other.unselectAll(true);
                        }
                    }
                }
                onChange(selection.length > 0 ? int(selection[0].id) : null);
            };
        }
    }

    disableRowSelection() {
        for (const stock of [...COSTS.map((cost) => this.rowStocks[cost]), this.unknownStock]) {
            if (stock === null || stock === undefined) {
                continue;
            }
            stock.unselectAll(true);
            stock.setSelectionMode('none');
            stock.onSelectionChange = undefined;
        }
    }

    /**
     * 自分の準備場のカード（本体）を 1 枚選べるようにする（004・058 の除外）。
     *
     * @param {number} playerId
     * @param {number[]} ids 選べるカードの ID
     * @param {(id: number | null) => void} onChange 選択が変わったとき（外したら null）
     */
    enablePrepSelection(playerId, ids, onChange) {
        const stock = this.areas[playerId]?.prep;
        if (stock === undefined) {
            return;
        }
        const selectable = new Set(ids);
        stock.setSelectionMode('single', stock.getCards().filter((/** @type {MjCard} */ c) => selectable.has(int(c.id))));
        stock.onSelectionChange = (/** @type {MjCard[]} */ selection) => onChange(selection.length > 0 ? int(selection[0].id) : null);
    }

    /** @param {number} playerId */
    disablePrepSelection(playerId) {
        const stock = this.areas[playerId]?.prep;
        if (stock === undefined) {
            return;
        }
        stock.unselectAll(true);
        stock.setSelectionMode('none');
        stock.onSelectionChange = undefined;
    }

    /**
     * 準備場・整備場の stock のカードを、max 枚まで選べるようにする（ABYSS の効果の選択。022 §8）。max が 1 なら単一の選択。
     * 選べないカードは bga-cards が選べない見た目（mj-unselectable）にする。上限を超えた選びは、あとから選んだものを外す。
     *
     * @param {any} stock
     * @param {number[]} ids 選べるカードの ID
     * @param {number} max
     * @param {(ids: number[]) => void} onChange 選びが変わったとき（選んだ ID の一覧）
     */
    enableStockSelection(stock, ids, max, onChange) {
        const selectable = new Set(ids);
        stock.setSelectionMode(max > 1 ? 'multiple' : 'single', stock.getCards().filter((/** @type {MjCard} */ c) => selectable.has(int(c.id))));
        stock.onSelectionChange = (/** @type {MjCard[]} */ selection) => {
            while (max > 1 && selection.length > max) {
                stock.unselectCard(/** @type {MjCard} */ (selection.pop()), true);
            }
            onChange(selection.map((c) => int(c.id)));
        };
    }

    /** @param {any} stock */
    disableStockSelection(stock) {
        stock.unselectAll(true);
        stock.setSelectionMode('none');
        stock.onSelectionChange = undefined;
    }

    /**
     * 盤面に無いカード（山札の上など、本人にだけ見せるカード）を一時的に並べる。onSelect を渡すと 1 枚選べる。
     *
     * @param {string} label
     * @param {{ id: number, cardNo: number, art: number }[]} cards
     * @param {((id: number | null) => void) | null} onSelect
     */
    showChoicePanel(label, cards, onSelect) {
        this.openChoicePanel(label, cards.map((c) => this.toCard(c)));
        if (onSelect !== null && this.choiceStock !== null) {
            this.choiceStock.setSelectionMode('single');
            this.choiceStock.onSelectionChange = (/** @type {MjCard[]} */ selection) => onSelect(selection.length > 0 ? int(selection[0].id) : null);
        }
    }

    /**
     * 効果の選択（状態 27）の選択パネル。max 枚まで選ばせる（max が 1 なら単一の選択）。
     * 盤面に同じカードがあっても要素が重ならないよう、パネル用の別の ID で並べ、選択は元の ID で返す。
     *
     * 候補の文字は 3 通り（024）:
     * - `zone` がある: 場所ごとのまとまり（見出し = 場所の名前と枚数、と、その場所のカード）を作り、左から右へ並べる（幅に入らなければ次の段へ折り返す）。まとまりの順は PICK_ZONE_ORDER、まとまりの中は渡された順。
     *   `caption` は場所以外の状態（整備場の横向きなど）で、カードの下（面の外）に出す。
     * - `caption` だけ: カードの下（面の外）に出す（assign の場所の文字）。
     * - `head`: カードの上（面の外）の見出し（A111 の Now / After flipping）。
     *
     * @param {string} label
     * @param {{ id: number, cardNo: number, art: number, zone?: string, caption?: string, head?: string }[]} cards
     * @param {number} max
     * @param {(ids: number[]) => void} onChange
     */
    showPickPanel(label, cards, max, onChange) {
        const sectioned = cards.some((c) => c.zone !== undefined);
        const rank = (/** @type {string | undefined} */ zone) => {
            const i = PICK_ZONE_ORDER.indexOf(zone ?? '');
            return i < 0 ? PICK_ZONE_ORDER.length : i;
        };
        const list = sectioned ? [...cards].sort((a, b) => rank(a.zone) - rank(b.zone)) : cards; // sort は安定
        this.openChoicePanel(label, list.map((c) => /** @type {MjCard} */ ({ ...this.toCard(c), id: `pick-${int(c.id)}` })), true);
        const stock = this.choiceStock;
        const holder = document.getElementById('mj-choice-cards');
        if (stock === null || holder === null) {
            return;
        }
        /** @type {Map<string, HTMLElement>} 場所（見出しのない場所は ''）→ まとまりの中のカードの並び */
        const groups = new Map();
        for (const c of list) {
            const card = stock.getCards().find((/** @type {MjCard} */ x) => x.id === `pick-${int(c.id)}`);
            const element = card === undefined ? null : stock.getCardElement(card);
            if (element === null || element === undefined) {
                continue;
            }
            if (sectioned) {
                // 場所ごとのまとまり（見出し + カードの並び）を作り、カードの要素を移す。stock は 1 つのまま（選択・removeAll は子孫の要素でも動く）
                const text = c.zone === undefined ? '' : placeHeading(c.zone, list.filter((x) => x.zone === c.zone).length);
                const key = text === '' ? '' : String(c.zone);
                let cardsEl = groups.get(key);
                if (cardsEl === undefined) {
                    const group = document.createElement('div');
                    group.className = 'mj-choice-group';
                    if (text !== '') {
                        const head = document.createElement('div');
                        head.className = 'mj-choice-head';
                        head.textContent = text;
                        group.appendChild(head);
                    }
                    cardsEl = document.createElement('div');
                    cardsEl.className = 'mj-choice-group-cards';
                    group.appendChild(cardsEl);
                    holder.appendChild(group);
                    groups.set(key, cardsEl);
                }
                cardsEl.appendChild(element);
            }
            for (const [cls, text, flag] of /** @type {[string, string | undefined, string][]} */ ([['mj-place-caption', c.caption, 'mj-has-caption'], ['mj-pick-head', c.head, 'mj-has-head']])) {
                if (text !== undefined && text !== '') {
                    const span = document.createElement('span');
                    span.className = cls;
                    span.textContent = text;
                    element.appendChild(span);
                    element.classList.add(flag);
                }
            }
        }
        if (sectioned) {
            holder.classList.add('mj-pick-grouped');
        }
        stock.setSelectionMode(max > 1 ? 'multiple' : 'single');
        stock.onSelectionChange = (/** @type {MjCard[]} */ selection) => {
            while (max > 1 && selection.length > max) {
                stock.unselectCard(/** @type {MjCard} */ (selection.pop()), true);
            }
            onChange(selection.map((c) => int(String(c.id).replace('pick-', ''))));
        };
    }

    /**
     * 解決の選択用のパネルを開いて、カードを並べる。
     *
     * @param {string} label
     * @param {MjCard[]} cards
     * @param {boolean} [marked] 選べる・選べない・選んだ見た目を、盤面の選択と同じ枠にする（効果の選択。既存の選択は既定のまま）
     */
    openChoicePanel(label, cards, marked = false) {
        this.hideChoicePanel();
        const root = document.getElementById('mj-choice');
        const holder = document.getElementById('mj-choice-cards');
        if (root === null || holder === null) {
            return;
        }
        const labelEl = root.querySelector('.mj-label');
        if (labelEl !== null) {
            labelEl.textContent = label;
        }
        root.hidden = false;
        this.choiceStock = new BgaCards.LineStock(this.cardsManager, holder, marked
            ? {
                gap: '8px',
                wrap: 'wrap',
                selectableCardStyle: { class: 'mj-selectable' },
                unselectableCardStyle: { class: 'mj-unselectable' },
                selectedCardStyle: { class: 'mj-selected' },
            }
            : { gap: '8px', wrap: 'wrap' });
        const stock = this.choiceStock;
        this.withoutAnimation(() => stock.addCards(cards));
        this.scrollToChoicePanel();
    }

    /** 選択パネルが画面外にあっても見落とさないよう、中央へスクロールする。 */
    scrollToChoicePanel() {
        const root = document.getElementById('mj-choice');
        if (root !== null && !root.hidden) {
            root.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }
    }

    hideChoicePanel() {
        if (this.choiceStock !== null) {
            const stock = this.choiceStock;
            // 同じ要素に stock を重ねて登録しない（Studio のコンソールに「A stock is already registered」が出る）
            this.withoutAnimation(() => stock.removeAll?.());
            this.cardsManager.removeStock(stock);
            this.choiceStock = null;
        }
        const root = document.getElementById('mj-choice');
        const holder = document.getElementById('mj-choice-cards');
        if (holder !== null) {
            holder.innerHTML = '';
            holder.classList.remove('mj-pick-grouped');
        }
        if (root !== null) {
            root.hidden = true;
        }
    }

    /**
     * 盤面のカードを強調表示する（009・014 の対象など。空配列で解除）。
     *
     * @param {number[]} ids
     */
    highlightCards(ids) {
        for (const el of this.highlighted) {
            el.classList.remove('mj-highlight');
        }
        this.highlighted = [];
        for (const id of ids) {
            const found = this.locate(id);
            const el = found === null ? null : found.stock.getCardElement(found.card);
            if (el !== null && el !== undefined) {
                el.classList.add('mj-highlight');
                this.highlighted.push(el);
            }
        }
    }

    // ---- 通知 -------------------------------------------------------------

    setupNotifications() {
        this.bga.notifications.setupPromiseNotifications({});
    }

    /**
     * 統計の一部を差分で更新する（通知の途中の見た目用。countersUpdate が最終的な値で上書きする）。
     *
     * @param {number} playerId
     * @param {Partial<Record<'deckCount' | 'facedownCount' | 'acquiredCount' | 'prepCount', number>>} delta
     */
    bumpStats(playerId, delta) {
        const s = this.stats[playerId];
        if (s === undefined) {
            return;
        }
        for (const [key, value] of Object.entries(delta)) {
            const k = /** @type {'deckCount' | 'facedownCount' | 'acquiredCount' | 'prepCount'} */ (key);
            s[k] = Math.max(0, s[k] + value);
        }
        this.syncPiles(playerId);
        this.refreshStats(playerId);
    }

    /**
     * 山札・裏向きの山の枚数表示を stats に合わせる。
     *
     * @param {number} playerId
     */
    syncPiles(playerId) {
        const s = this.stats[playerId];
        const area = this.areas[playerId];
        if (s === undefined || area === undefined) {
            return;
        }
        // 移動先を先に表示してから、カード（枚数）を加える
        this.syncVisibility(playerId);
        this.describePiles(playerId);
        if (area.deck.getCardNumber() !== s.deckCount) {
            area.deck.setCardNumber(s.deckCount);
        }
        if (area.facedown.getCardNumber() !== s.facedownCount) {
            area.facedown.setCardNumber(s.facedownCount);
        }
    }

    /**
     * @param {{ round: number }} args
     */
    async notif_roundStarted(args) {
        this.gamedatas.round = args.round;
        this.chosen.clear();
        this.prepOver = false;
        this.exploreSuppressed.clear();
        this.exploreOrder = [];
        this.exploreIndex = -1;
        if (this.lockedCardId !== null) {
            this.markLocked(this.lockedCardId, false);
            this.lockedCardId = null;
        }
        for (const s of Object.values(this.stats)) {
            s.isHalved = false;
            s.prepFinished = false;
            s.output = null;
        }
        this.refreshAllStats();
    }

    /** 選択済みの印だけを出す（内容は載らない。007 N3） */
    async notif_prepMarked(/** @type {{ player_id: number }} */ args) {
        this.chosen.add(int(args.player_id));
        this.refreshStats(int(args.player_id));
    }

    /** 自分の他のタブの同期用（I-04 の状態ハンドラが表示する）。盤面には出さない */
    async notif_prepChoiceRecorded() {}

    async notif_prepForced() {}

    /** 開示された選択。盤面は cardDrawn などで更新し、ここでは「選択済み」の印だけ外す */
    async notif_choiceRevealed(/** @type {{ player_id: number, choice?: string }} */ args) {
        this.chosen.delete(int(args.player_id));
        // ストップした人は準備終了になる（山札 0 枚の強制ストップも同じ通知）
        if (args.choice === 'stop' && this.stats[int(args.player_id)] !== undefined) {
            this.stats[int(args.player_id)].prepFinished = true;
        }
        this.refreshStats(int(args.player_id));
    }

    /**
     * 山札の上から引いたカードを準備場に置く（N6）。
     *
     * @param {{ player_id: number, card: any, order: number }} args
     */
    async notif_cardDrawn(args) {
        const playerId = int(args.player_id);
        const area = this.areas[playerId];
        if (area === undefined) {
            return;
        }
        this.bumpStats(playerId, { deckCount: -1, prepCount: 1 });
        // 新しいカードは先頭（一番上）へ置く
        await area.prep.addCard(this.toCard(args.card, { stack: int(args.order) * STACK_STEP }), { index: 0, fromElement: area.deck.getElement() });
        this.refreshFaceNumbers(playerId);
    }

    /**
     * 046 の付加カード（N14）。本体の直後に置く。
     *
     * @param {{ player_id: number, host_card_id: number, card: any }} args
     */
    async notif_attachedCardDrawn(args) {
        const playerId = int(args.player_id);
        const area = this.areas[playerId];
        if (area === undefined) {
            return;
        }
        const hostId = int(args.host_card_id);
        const host = this.locate(hostId);
        this.bumpStats(playerId, { deckCount: -1 });
        if (host !== null && host.card.hasAttached !== true) {
            await this.updateCard(hostId, { hasAttached: true });
        }
        const hostIndex = area.prep.getCards().findIndex((/** @type {MjCard} */ c) => c.id === hostId);
        const lastAttached = area.prep.getCards().reduce((/** @type {number} */ acc, /** @type {MjCard} */ c, /** @type {number} */ i) => (c.attachedTo === hostId ? i : acc), hostIndex);
        const attachedCount = area.prep.getCards().filter((/** @type {MjCard} */ c) => c.attachedTo === hostId).length;
        await area.prep.addCard(this.toCard(args.card, { attachedTo: hostId, stack: (host?.card.stack ?? 0) + attachedStackOffset(attachedCount + 1) }), { index: lastAttached + 1, fromElement: area.deck.getElement() });
        this.refreshFaceNumbers(playerId);
    }

    /** ストップしたプレイヤーが山札の上から伏せた 1 枚（中身は誰にも見えない。N7） */
    async notif_faceDownSet(/** @type {{ player_id: number }} */ args) {
        this.bumpStats(int(args.player_id), { deckCount: -1, facedownCount: 1 });
    }

    /** 1 人だけがドローしたカードを横向きにする（N8） */
    async notif_cardSideways(/** @type {{ player_id: number, card_id: number }} */ args) {
        const s = this.stats[int(args.player_id)];
        if (s !== undefined) {
            s.isHalved = true;
            this.refreshStats(int(args.player_id));
        }
        await this.updateCard(int(args.card_id), { sideways: true });
        this.refreshFaceNumbers(int(args.player_id));
    }

    /**
     * 準備場から山札へ戻す（N12）。
     *
     * @param {{ player_id: number, card_id: number, attached_id?: number | null }} args
     */
    async notif_cardReturned(args) {
        const playerId = int(args.player_id);
        const area = this.areas[playerId];
        const ids = [int(args.card_id), ...(args.attached_id === null || args.attached_id === undefined ? [] : [int(args.attached_id)])];
        let removedPrep = 0;
        for (const id of ids) {
            const found = this.locate(id);
            if (found !== null && area !== undefined) {
                await found.stock.removeCard(found.card, { slideTo: area.deck.getElement() });
                removedPrep += found.stock === area.prep && found.card.attachedTo === undefined ? 1 : 0;
            }
        }
        this.bumpStats(playerId, { deckCount: ids.length, prepCount: -removedPrep });
    }

    async notif_deckShuffled(/** @type {{ player_id: number }} */ args) {
        await this.areas[int(args.player_id)]?.deck.shuffle();
    }

    /**
     * ゲームから除外（N20）。除外されたカードは消す。
     *
     * @param {{ player_id: number, card: any, attached_card?: any, from: string, to?: string }} args
     */
    async notif_cardsRemoved(args) {
        const playerId = int(args.player_id);
        const cards = [args.card, args.attached_card].filter((c) => c !== null && c !== undefined);
        for (const raw of cards) {
            const found = this.locate(int(raw.id));
            if (found !== null) {
                await found.stock.removeCard(found.card, { fadeOut: true });
            }
        }
        this.trimRowSlots();
        if (args.from === 'dock') {
            // 整備場から除外した（021 §13-3）。見えているカードは上で消えている。持ち主の整備場の一覧からも外す
            const entries = this.dockEntries[playerId];
            if (entries !== undefined) {
                const ids = new Set(cards.map((raw) => int(raw.id)));
                this.dockEntries[playerId] = entries.filter((entry) => !ids.has(entry.id));
                this.renderDock(playerId);
            }
        }
        if (args.to === 'void') {
            for (const raw of cards) {
                this.voidCards.push(voidEntry(raw, playerId));
            }
            this.renderVoid();
        }
        const delta = /** @type {Record<string, Partial<Record<'deckCount' | 'facedownCount' | 'acquiredCount' | 'prepCount', number>>>} */ ({
            prep: { prepCount: -1 }, deck: { deckCount: -1 }, facedown: { facedownCount: -1 }, acquired: { acquiredCount: -1 },
        });
        this.bumpStats(playerId, delta[args.from] ?? {});
    }

    /**
     * 探査場の列にカードを足す（N21）。
     *
     * @param {{ cost: number, slot: number, card: any }} args
     */
    async notif_rowCardAdded(args) {
        await this.addRowCard(int(args.cost), int(args.slot), args.card);
    }

    /**
     * 帰還フェイズ③の補充の前に、列のカードをスロット 0 の側（探査山札から遠い端。ROW_SLOT0_EDGE）へ詰める（作者の指示 2026-11-18、019 §9.2 で向きを反転）。動くカードだけが届く。
     * 向きは CSS（.mj-row-slots）が決めるので、ここはスロット番号を動かすだけ。
     * SlotStock.addCard は、同じ stock の中のカードを別のスロットへ動かせる（bga-cards 1.x）。
     * アニメーションが無効のとき・リプレイでは bga-cards が即座に置く。
     *
     * @param {{ cost: number, cards: { id: number, slot: number }[] }} args
     */
    async notif_rowCompacted(args) {
        const stock = this.rowStocks[int(args.cost)];
        if (stock === undefined) {
            return;
        }
        const moves = [];
        for (const entry of args.cards) {
            const card = stock.getCards().find((/** @type {MjCard} */ c) => c.id === int(entry.id));
            if (card !== undefined) {
                // card.slot を更新しておく（trimRowSlots が使う）
                moves.push(stock.addCard({ ...card, slot: int(entry.slot) }));
            }
        }
        await Promise.all(moves);
        this.trimRowSlots();
    }

    /**
     * @param {{ cost: number, cards: { slot: number, card: any }[] }} args
     */
    async notif_rowRefilled(args) {
        const cost = int(args.cost);
        for (const entry of args.cards) {
            await this.addRowCard(cost, int(entry.slot), entry.card);
        }
        this.trimRowSlots();
    }

    /**
     * @param {number} cost
     * @param {number} slot
     * @param {any} raw
     */
    async addRowCard(cost, slot, raw) {
        const stock = this.rowStocks[cost];
        if (stock === undefined) {
            return;
        }
        if (!stock.getSlotsIds().includes(slot)) {
            stock.addSlotsIds([slot]); // 011 で規定枚数を超えるとき
            this.updateLayout();
        }
        this.pileCounts[cost] = Math.max(0, (this.pileCounts[cost] ?? 0) - 1);
        this.exploreDecks[cost].setCardNumber(this.pileCounts[cost]);
        this.updatePileMarks();
        await stock.addCard(this.toCard(raw, { slot }), { fromElement: this.exploreDecks[cost].getElement() });
    }

    /**
     * 138 の入れ替え（N17）。列のカードは山札の上へ（シャッフルしない）、持ち主の山札の上のカードが列へ。
     * 108 が予約した列のカードを入れ替えたときは、予約も終わる。
     *
     * @param {{ cost: number, slot: number, card: any, row_card_id: number }} args
     */
    async notif_wormholeSwapped(args) {
        if (this.lockedCardId === int(args.row_card_id)) {
            this.lockedCardId = null;
        }
        const found = this.locate(int(args.row_card_id));
        if (found !== null) {
            await found.stock.removeCard(found.card, { fadeOut: true });
        }
        await this.rowStocks[int(args.cost)]?.addCard(this.toCard(args.card, { slot: int(args.slot) }));
    }

    /**
     * 探査での獲得（N25）。列・未確認帯域・探査山札の上から獲得カードへ飛ぶ。効果による獲得も同じ通知（from が unknown のときは未確認帯域から）。
     * to が deckTop のとき（A109・A114）は、獲得カードでなく持ち主の山札の上へ。
     *
     * @param {{ player_id: number, card: any, from: string, to?: string, cost?: number }} args
     */
    async notif_cardAcquired(args) {
        const playerId = int(args.player_id);
        const area = this.areas[playerId];
        if (area === undefined) {
            return;
        }
        const card = this.toCard(args.card);
        const cost = int(args.cost ?? 0);
        const fromDeck = args.from === 'deck' && this.exploreDecks[cost] !== undefined;
        if (fromDeck) {
            this.pileCounts[cost] = Math.max(0, (this.pileCounts[cost] ?? 0) - 1);
            this.exploreDecks[cost].setCardNumber(this.pileCounts[cost]);
            this.updatePileMarks();
        }
        if (args.to === 'deckTop') {
            // 獲得して山札の上に置く（A109・A114）。見えている置き場（探査列・Unknown）のカードは山札へ飛ぶ。山札の上のカードは公開されずに山札へ入る
            this.bumpStats(playerId, { deckCount: 1 });
            const found = this.locate(int(card.id));
            if (found !== null) {
                await found.stock.removeCard(found.card, { slideTo: area.deck.getElement() });
            }
            this.trimRowSlots();
            return;
        }
        this.bumpStats(playerId, { acquiredCount: 1 });
        await area.acquired.addCard(card, fromDeck ? { fromElement: this.exploreDecks[cost].getElement() } : {});
        this.trimRowSlots();
    }

    /**
     * お守りの移動（N28）。通知は強 → 弱の順に 1 枚ずつ届き、受け口は animation の終わりまで await するので、直列に動く（022 §7-3）。
     * 持ち主が変わらない通知（from と to が同じ）は動かさず、1 回強調する。strong（021 §13-3）がなければ、いまの記録・cardInfo の強弱を使う。
     *
     * @param {{ player_id: number, from_player_id?: number, card: any, strong?: boolean }} args
     */
    async notif_amuletMoved(args) {
        const to = int(args.player_id);
        const card = this.toCard(args.card);
        const cardId = int(card.id);
        const known = this.amulets[cardId];
        const from = known?.holder ?? (args.from_player_id === undefined ? null : int(args.from_player_id));
        const strong = typeof args.strong === 'boolean' ? args.strong : (known?.strong ?? this.cardInfo[card.cardNo]?.amuletStrength === 'strong');
        this.amulets[cardId] = { holder: to, strong };
        if (from === to) {
            await this.pulseAmulet(cardId);
            return;
        }
        this.syncVisibility(to);
        this.placeAmuletTag(cardId, to);
        await this.areas[to]?.charm.addCard(card);
        if (from !== null) {
            this.syncVisibility(from);
        }
    }

    /**
     * お守りを裏返す（A111。021 §13-3 の amuletFlipped。022 §7-5）。cardNo（面）が変わるので、持ち主の領域で短いクロスフェード（0.3 秒）で置き換える。
     * アニメーションを切っているときは即時。強弱は表裏で同じ。
     *
     * @param {{ player_id: number, from_card_no?: number, to_card_no?: number, card: any }} args
     */
    async notif_amuletFlipped(args) {
        const card = this.toCard(args.card);
        const cardId = int(card.id);
        const found = this.locate(cardId);
        if (found === null) {
            return;
        }
        const el = this.animationsOn() ? found.stock.getCardElement(found.card) : null;
        let ghost = null;
        if (el instanceof HTMLElement && el.parentElement !== null) {
            // 古い面の写しを重ね、新しい面の上で消していく（写しは操作を受けない）
            ghost = /** @type {HTMLElement} */ (el.cloneNode(true));
            ghost.removeAttribute('id');
            for (const node of ghost.querySelectorAll('[id]')) {
                node.removeAttribute('id');
            }
            ghost.removeAttribute('data-mj-key');
            ghost.setAttribute('aria-hidden', 'true');
            ghost.classList.add('mj-amulet-ghost');
            ghost.style.left = `${el.offsetLeft}px`;
            ghost.style.top = `${el.offsetTop}px`;
            ghost.style.width = `${el.offsetWidth}px`;
            ghost.style.height = `${el.offsetHeight}px`;
            el.parentElement.append(ghost);
        }
        await this.updateCard(cardId, { cardNo: card.cardNo, art: card.art });
        if (ghost !== null) {
            await new Promise((resolve) => setTimeout(resolve, AMULET_FADE_MS));
            ghost.remove();
        }
    }

    /**
     * 持ち主が変わらないお守りを 1 回強調する（アニメーションを切っているときは何もしない。最終の状態は変わらない）。
     *
     * @param {number} cardId
     */
    async pulseAmulet(cardId) {
        const found = this.animationsOn() ? this.locate(cardId) : null;
        const el = found === null ? null : found.stock.getCardElement(found.card);
        if (!(el instanceof HTMLElement)) {
            return;
        }
        const had = el.classList.contains('mj-highlight');
        el.classList.add('mj-highlight');
        await new Promise((resolve) => setTimeout(resolve, AMULET_PULSE_MS));
        if (!had) {
            el.classList.remove('mj-highlight');
        }
    }

    /**
     * 帰還フェイズで全カードが山札へ戻る（N29）。整備場の縦向きのカードも山札へ混ざる（022 §4-8。作り直しの後に横向きが縦向きになるのは、
     * 続く dockTurned（reason = return）が運ぶ）。
     * 整備場から混ざったカードは、gathered に含まれているか、fromDock（021 §13-3。混ぜた整備場のカード ID。プレイヤー ID => ID の配列、または ID の配列）で来る。
     * どちらの形でも動くようにしてある（サーバーの形は I-45 で確定する）。
     *
     * @param {{ gathered: Record<string, number[]>, counts: Record<string, number>, fromDock?: Record<string, number[]> | number[] }} args
     */
    async notif_cardsGatheredToDecks(args) {
        const moves = [];
        /** @type {Set<number>} 整備場から混ざったカードを持つプレイヤー */
        const dockPlayers = new Set();
        for (const [pid, ids] of Object.entries(args.gathered)) {
            const playerId = int(pid);
            const area = this.areas[playerId];
            const fromDock = Array.isArray(args.fromDock) ? args.fromDock : args.fromDock?.[pid] ?? [];
            const all = [...new Set([...ids, ...fromDock].map(int))];
            const entries = this.dockEntries[playerId];
            for (const id of all) {
                const found = this.locate(id);
                if (found !== null && area !== undefined) {
                    // 一度に動かす枚数に上限を置く（022 §6-5・U-12。6 人で約 70 枚）。超えたぶんは動かさず取り除く
                    moves.push(found.stock.removeCard(found.card, moves.length < GATHER_ANIMATION_MAX ? { slideTo: area.deck.getElement() } : undefined));
                }
                if (entries !== undefined && entries.some((entry) => entry.id === id)) {
                    this.dockEntries[playerId] = this.dockEntries[playerId].filter((entry) => entry.id !== id);
                    dockPlayers.add(playerId);
                }
            }
        }
        await Promise.all(moves);
        for (const playerId of dockPlayers) {
            this.renderDock(playerId);
        }
        for (const [pid, count] of Object.entries(args.counts)) {
            const s = this.stats[int(pid)];
            if (s !== undefined) {
                Object.assign(s, { deckCount: int(count), facedownCount: 0, acquiredCount: 0, prepCount: 0, outputNow: 0, output: null, isHalved: false });
                this.syncPiles(int(pid));
            }
        }
        this.refreshAllStats();
    }

    /**
     * 件数・探査出力の更新（N33）。変更があった者だけが来る。
     *
     * @param {{ players?: Record<string, Partial<MjStats>>, piles?: Record<string, number> }} args
     */
    async notif_countersUpdate(args) {
        for (const [pid, values] of Object.entries(args.players ?? {})) {
            Object.assign(this.gamedatas.players[pid] ?? {}, values); // I-05 由来: gamedatas も最新に保つ
            this.storeRigCards(int(pid), /** @type {any} */ (values).rigCards);
            this.refreshFaceNumbers(int(pid));
            const s = this.stats[int(pid)];
            if (s === undefined) {
                continue;
            }
            const dockShown = this.dockEntries[int(pid)]?.length;
            if (values.dockCount !== undefined && dockShown !== undefined && dockShown !== int(values.dockCount)) {
                // 整備場の枚数が、画面が通知から数えた枚数と食い違う。受け取っていない整備場の変化がある（開発者向けの警告）
                console.warn(`dockCount mismatch: player ${pid} server ${values.dockCount} client ${dockShown}`);
            }
            for (const key of /** @type {const} */ (['deckCount', 'facedownCount', 'acquiredCount', 'prepCount', 'outputNow', 'dockCount'])) {
                if (values[key] !== undefined) {
                    s[key] = int(values[key]);
                }
            }
            this.syncPiles(int(pid));
            this.refreshStats(int(pid));
        }
        for (const [cost, count] of Object.entries(args.piles ?? {})) {
            this.pileCounts[int(cost)] = int(count);
            this.exploreDecks[int(cost)]?.setCardNumber(int(count));
        }
        this.updatePileMarks();
    }

    /** 名声の合計（N34）。オプション有効時にプレイヤーにだけ届く */
    async notif_fameUpdate(/** @type {{ fame: Record<string, number> }} */ args) {
        for (const [pid, fame] of Object.entries(args.fame)) {
            if (this.stats[int(pid)] !== undefined) {
                this.stats[int(pid)].fame = int(fame);
                this.refreshStats(int(pid));
            }
        }
    }

    /** 最終得点（N35）。終了時は全員に公開する */
    async notif_finalScore(/** @type {{ player_id: number, fame: number, deck_cards?: any[], unknown_acquired?: boolean, symbols?: Record<string, number>, earth?: number }} */ args) {
        this.gameEnded = true;
        if (args.deck_cards !== undefined) {
            // ABYSS を使う卓だけ、通知の値から同点処理の欄も出す（再読み込みと同じ形にする。使わない卓は従来どおり欄を出さない）
            const summary = abyssEnabled && args.symbols !== undefined
                ? toTieSummary({ fame: args.fame, unknown: args.unknown_acquired, ...args.symbols, earth: args.earth })
                : undefined;
            this.showFinalDeck(int(args.player_id), args.deck_cards, summary);
        }
        const s = this.stats[int(args.player_id)];
        if (s !== undefined) {
            s.fame = int(args.fame);
        }
        this.refreshAllStats();
    }

    async notif_exploreStarted() {
        this.prepOver = true;
        this.exploreIndex = -1;
        this.refreshAllStats();
    }

    /** @param {{ player_id: number, output: number, halved: boolean }} args */
    async notif_exploreOutputDecided(args) {
        const s = this.stats[int(args.player_id)];
        if (s !== undefined) {
            s.output = int(args.output);
            s.isHalved = args.halved === true;
            this.refreshStats(int(args.player_id));
        }
    }

    /** @param {{ order: number[] }} args */
    async notif_exploreOrderDecided(args) {
        this.exploreOrder = args.order.map(int);
        this.refreshAllStats();
    }

    /** @param {{ player_id: number, index: number }} args */
    async notif_exploreTurnStarted(args) {
        this.exploreIndex = int(args.index);
        this.refreshAllStats();
        // AI の手番はアクティブなプレイヤーがいない（前の手番の人のまま）。ステータスバーを AI の手番にして、操作を消す
        if (isAiId(args.player_id) && !this.gameEnded) {
            this.showAiExploring();
        }
    }

    /** AI の探査手番のステータスバー（操作ボタンは出さない） */
    showAiExploring() {
        this.bga.statusBar.removeActionButtons();
        this.bga.statusBar.setTitle(_('AI is exploring'));
    }

    async notif_explorePassed() {}

    /** AI のダイス（N40）。AI の選択の開示（choiceRevealed）の前に届く。出目を転がして確定し、次に振るまで残す */
    async notif_aiDiceRolled(/** @type {{ die: number, prep_count: number, choice: string }} */ args) {
        this.aiRoll = this.toAiRoll(args);
        await this.renderAiDice(true);
    }

    /** AI の探査の理由（N41。reason が none のとき cost は null）。盤面は cardAcquired などで動くので、ここはログだけ */
    async notif_aiTargetChosen() {}

    /** ゲーム終了時の AI との勝敗（N42）。2 人とも負けなら、結果の見出しに文を出す */
    async notif_aiOutcome(/** @type {{ ai_fame: number, both_lost: boolean }} */ args) {
        this.aiOutcome = { aiFame: int(args.ai_fame), bothLost: args.both_lost === true };
        this.renderAiOutcome();
    }

    // ログだけで盤面に反映しない通知（効果の UI は I-09 以降）
    async notif_effectSuppressed() {}

    /**
     * ストップをドローに変えた（stopSwitched。A136・A120）。裏向きのカードが表になって準備場に入る（準備終了ではなくなる）。
     *
     * @param {{ player_id: number, card: { id: number, cardNo: number, art: number }, order: number }} args
     */
    async notif_stopSwitched(args) {
        const playerId = int(args.player_id);
        const area = this.areas[playerId];
        if (area === undefined) {
            return;
        }
        const s = this.stats[playerId];
        if (s !== undefined) {
            s.prepFinished = false;
        }
        this.bumpStats(playerId, { facedownCount: -1, prepCount: 1 });
        await area.prep.addCard(this.toCard(args.card, { stack: int(args.order) * STACK_STEP }), { index: 0, fromElement: area.facedown.getElement() });
        this.refreshFaceNumbers(playerId);
        this.refreshStats(playerId);
    }

    /** 「ドローに変えるか」を決めた人がいる（決めた内容は載らない。全員が決めるまで非公開）。盤面は変えない */
    async notif_switchDecided() {}

    /**
     * 探査開始時の効果が働いた（A124 の手番の順・A135・A152 の探査中の抑止）。kind = suppress のとき、止められた人（targets）の
     * パネルに「Effects stopped」の印を出す。発動元のカードは強調しない（ログに載る）。手番の順は exploreOrderDecided が更新する。
     *
     * @param {{ kind?: string, targets?: number[] }} args
     */
    async notif_exploreStartEffect(args) {
        if (args.kind !== 'suppress') {
            return;
        }
        for (const target of args.targets ?? []) {
            this.exploreSuppressed.add(int(target));
            this.refreshStats(int(target));
        }
    }

    /**
     * 同じ人への次の効果の要求（本人だけ。通知 effectRequest。022 §8-3c）。状態 27 の画面を、新しい要求で作り直す。
     *
     * @param {{ request: EffectRequest }} args
     */
    async notif_effectRequest(args) {
        this.effectChoice?.onNewRequest(args.request);
    }

    /**
     * 効果の選択待ちの一覧の更新（全員。通知 effectPending）。
     *
     * @param {{ pending: { playerId: number, sourceCardId: number, sourceCardNo: number }[] }} args
     */
    async notif_effectPending(args) {
        this.effectChoice?.onNewPending(args.pending);
    }

    async notif_podDecided() {}

    async notif_podKept() {}

    async notif_copySourceChosen() {}

    async notif_wormholeRevealed() {}

    async notif_wormholeKept() {}

    /** 007 が保持した列のカードに印を付ける（N18）。ラウンドの終わりまで */
    async notif_laserSightLocked(/** @type {{ card: any }} */ args) {
        this.lockedCardId = int(args.card.id);
        this.markLocked(this.lockedCardId, true);
    }

    async notif_deckLooked() {}

    async notif_nextChoiceRecorded() {}

    async notif_beaconPlaced() {}

    /** ゲーム終了条件の成立（N35 より前）。最終ラウンドのバナーを出す */
    async notif_gameEndTriggered(/** @type {{ reason?: string }} */ args) {
        this.showLastTurnBanner(args.reason ?? 'pile8');
    }
}
