<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Material;

/**
 * 効果の種類（008 §1.6）。共通ハンドラと固有ハンドラ。
 */
enum EffectKind: string
{
    case DeckTopPeek = 'DECK_TOP_PEEK';
    case DeckSearchToTop = 'DECK_SEARCH_TO_TOP';
    case ReturnAndRedraw = 'RETURN_AND_REDRAW';
    case ExtraPrepareFinished = 'EXTRA_PREPARE_FINISHED';
    case NextChoiceRestriction = 'NEXT_CHOICE_RESTRICTION';
    case DrawSuppression = 'DRAW_SUPPRESSION';
    case CostModifier = 'COST_MODIFIER';
    case ExploreBan = 'EXPLORE_BAN';
    case PowerSelfBonus = 'POWER_SELF_BONUS';
    case PowerRewrite = 'POWER_REWRITE';
    case PowerNegate = 'POWER_NEGATE';
    case PowerReference = 'POWER_REFERENCE';
    case FameBonus = 'FAME_BONUS';
    case AcquireExcludePrep = 'ACQUIRE_EXCLUDE_PREP';
    case MarkTopAfterShuffle = 'MARK_TOP_AFTER_SHUFFLE';
    case LockRowCard = 'LOCK_ROW_CARD';
    case CopyDrawEffect = 'COPY_DRAW_EFFECT';
    case AddPileTopToRow = 'ADD_PILE_TOP_TO_ROW';
    case AdditionalExplore = 'ADDITIONAL_EXPLORE';
    case FreeAcquire = 'FREE_ACQUIRE';
    case SwapRowWithDeckTop = 'SWAP_ROW_WITH_DECK_TOP';
    case ReturnDrawnCard = 'RETURN_DRAWN_CARD';
    case AttachCard = 'ATTACH_CARD';
    case ExcludeFromDeck = 'EXCLUDE_FROM_DECK';

    // ---- ABYSS（021 §4-2）。名前だけで、動きは 5C の後のタスク（I-41〜I-45）で足す ----
    case CardDispose = 'CARD_DISPOSE';
    case DockTurn = 'DOCK_TURN';
    case DockMove = 'DOCK_MOVE';
    case Refill = 'REFILL';
    case GainToTop = 'GAIN_TO_TOP';
    case LookTopAnytime = 'LOOK_TOP_ANYTIME';
    case AmuletFlip = 'AMULET_FLIP';
    case AmuletPower = 'AMULET_POWER';
    case DrawTwice = 'DRAW_TWICE';
    case PrepStopToDraw = 'PREP_STOP_TO_DRAW';
    case DockSwapPrep = 'DOCK_SWAP_PREP';
    case TurnOrderAmongEqual = 'TURN_ORDER_AMONG_EQUAL';
    case AllOptional = 'ALL_OPTIONAL';
    case DeckBottomRefill = 'DECK_BOTTOM_REFILL';
    case SuppressOthers = 'SUPPRESS_OTHERS';
    case PowerBoostFilter = 'POWER_BOOST_FILTER';
    case AdditionalGainOnGain = 'ADDITIONAL_GAIN_ON_GAIN';
    case PrepLateAlways = 'PREP_LATE_ALWAYS';
}
