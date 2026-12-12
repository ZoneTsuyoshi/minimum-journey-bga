<?php

declare(strict_types=1);

// 行の長い英文を 1 つの文字列として持つ（clienttranslate が 1 つのリテラルを要求するため）
// phpcs:disable Generic.Files.LineLength
// 生成物。手で編集しない。`node scripts/import-revised-cards.mjs --source <revision のチェックアウト>` で作る（018 §3-4）。
// 入力の SHA-256:
//   cd3d381f7f112b773391042419989b3cd8a4b215834701cd27ad01a8c4e0db43  data/cards_v2.csv
//   d862fecfc6f81178fe0ed0dc5ed929272008a2a226bf5aae58be97a263af5a62  data/card_renumber.csv
//   c662e9d162db69531775a85ad826c811a1790b2f4f563d49c691e8de0315feec  data/en/cards.csv
//   fd51198992e3f798a820b376f8fa2387e17ab3f243530262fe95a2756d878032  data/en/flavor.csv
//   a5a6e2b0ff92e37a01df66d3b9c24d65e5c7b98e91991788a6615d40ffca34c1  data/icon_tokens.csv
//   9e3abd6e9b23e759cfc7b403245d88dc41f4788b159ae94d2468b79caf77fecc  card-effects.json

namespace Bga\Games\MinimumJourney\Material;

/**
 * カードの英語名・英語の効果文・フレーバー（019 §5.3。原文は revision の data/en/）。
 * BGA の翻訳機構に載せるため、全ての文字列を clienttranslate() で包む。
 * 効果文のトークン（[Power] [MilkyWay] [OnDraw] など）は revision の英語のまま持ち、クライアントがアイコンに置き換える。
 * 効果は発動条件ごとの 1 文で、CardDefinition の効果記述子と同じ順に並ぶ。
 * 初期カードのフレーバーは絵柄ごとに 1 つ（'flavors'。art − 1 の添字）、それ以外は 'flavor'。
 */
final class CardTexts
{
    /**
     * @return array<string, array{name: string, effects: list<array{trigger: Trigger, text: string}>, flavor?: string, flavors?: list<string>}> CardKey の値 => 英語の内容
     */
    public static function all(): array
    {
        return [
            CardKey::Flag->value => [
                'name' => clienttranslate('Flag'),
                'effects' => [],
                'flavors' => [
                    clienttranslate('Five stars, and a vow to come home.'),
                    clienttranslate('The crescent promises a full moon yet unseen.'),
                    clienttranslate('Wherever we go, the sun stays over this flag.'),
                    clienttranslate('The farther we go, the more we miss this blue.'),
                    clienttranslate('Like a comet: fast, and far.'),
                    clienttranslate('We\'ll find fuel for the way back out there.'),
                ],
            ],
            CardKey::Crew->value => [
                'name' => clienttranslate('Crew'),
                'effects' => [],
                'flavors' => [
                    clienttranslate('A journey without fear is no journey.'),
                    clienttranslate('One thumb says most of it.'),
                    clienttranslate('No mishaps, no stories.'),
                    clienttranslate('"Beep-boop" mostly means "nice to meet you."'),
                    clienttranslate('When the ears go up, something\'s coming.'),
                    clienttranslate('A bolt he tightens never comes loose.'),
                    clienttranslate('Paw pads flip star charts fastest.'),
                    clienttranslate('Flightless on Earth. Out here, I soar.'),
                    clienttranslate('The voyage isn\'t over until you\'re home.'),
                    clienttranslate('Don\'t know? Let\'s go and find out.'),
                    clienttranslate('A crew, like an army, flies on its stomach.'),
                    clienttranslate('To him, an all-night watch is just daytime.'),
                ],
            ],
            CardKey::StarterShip->value => [
                'name' => clienttranslate('Starter Ship'),
                'effects' => [],
                'flavors' => [
                    clienttranslate('The smaller the ship the farther it goes.'),
                    clienttranslate('Pack light, dream heavy.'),
                    clienttranslate('On these wings, first to the next star.'),
                    clienttranslate('Any fool can go up. Landing is the art.'),
                    clienttranslate('You never forget your first orbit.'),
                    clienttranslate('Ignition in three. No turning back.'),
                ],
            ],
            CardKey::ColonyCamp->value => [
                'name' => clienttranslate('Colony Camp'),
                'effects' => [
                    ['trigger' => Trigger::Gain, 'text' => clienttranslate('Banish 1 card in your rig.')],
                ],
                'flavor' => clienttranslate('Every frontier town was once one tent.'),
            ],
            CardKey::RobotArm->value => [
                'name' => clienttranslate('Robot Arm'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('Look at your top 2 cards and put them back in any order.')],
                ],
                'flavor' => clienttranslate('Even cosmic relics are seized by this one arm.'),
            ],
            CardKey::TornMap->value => [
                'name' => clienttranslate('Torn Map'),
                'effects' => [
                    ['trigger' => Trigger::Exploring, 'text' => clienttranslate('[MilkyWay]/[Laniakea]: [Cost]-1.')],
                ],
                'flavor' => clienttranslate('Half a map is still half the way.'),
            ],
            CardKey::LaserSight->value => [
                'name' => clienttranslate('Laser Sight'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('Choose 1 card in the row (not [Unknown]). Only you can gain it.')],
                ],
                'flavor' => clienttranslate('A star winked beyond the crosshairs.'),
            ],
            CardKey::ObservationSatellite->value => [
                'name' => clienttranslate('Observation Satellite'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('You may trigger the [OnDraw] of 1 [Solar]/[MilkyWay] card in the row.')],
                ],
                'flavor' => clienttranslate('Circling Earth, it was always looking out.'),
            ],
            CardKey::FickleDrill->value => [
                'name' => clienttranslate('Fickle Drill'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('You may redraw the previous card.')],
                ],
                'flavor' => clienttranslate('It spins when it\'s in the mood.'),
            ],
            CardKey::LeanDevManual->value => [
                'name' => clienttranslate('Lean Dev Manual'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('Look at your top card. Put it on the top or bottom.')],
                ],
                'flavor' => clienttranslate('Every sticky note is someone\'s all-nighter.'),
            ],
            CardKey::WideAreaRadar->value => [
                'name' => clienttranslate('Wide-Area Radar'),
                'effects' => [
                    ['trigger' => Trigger::Exploring, 'text' => clienttranslate('You may add the top card of 1 supply pile to the row.')],
                ],
                'flavor' => clienttranslate('A blip nobody can name, at the screen\'s edge.'),
            ],
            CardKey::TowableContainer->value => [
                'name' => clienttranslate('Towable Container'),
                'effects' => [
                    ['trigger' => Trigger::Exploring, 'text' => clienttranslate('You may explore 1 more card if the total [Cost] is within your Output.')],
                ],
                'flavor' => clienttranslate('Don\'t ask what\'s inside. Courier\'s code.'),
            ],
            CardKey::LocalMap->value => [
                'name' => clienttranslate('Local Map'),
                'effects' => [
                    ['trigger' => Trigger::Exploring, 'text' => clienttranslate('You may banish this card from your rig: [Cost]-2.')],
                ],
                'flavor' => clienttranslate('A map that\'s done its job stays here.'),
            ],
            CardKey::Recycler->value => [
                'name' => clienttranslate('Recycler'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('You may redraw all [Earth] in your rig.')],
                ],
                'flavor' => clienttranslate('One crew\'s junk is another\'s launchpad.'),
            ],
            CardKey::RoverProbe->value => [
                'name' => clienttranslate('Rover Probe'),
                'effects' => [
                    ['trigger' => Trigger::Exploring, 'text' => clienttranslate('If your Output is the lowest, [Cost]-2.')],
                ],
                'flavor' => clienttranslate('The smallest wheels roll the farthest.'),
            ],
            CardKey::PatriotRobot->value => [
                'name' => clienttranslate('Patriot Robot'),
                'effects' => [
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('+3 [Power] if your rig has a [Flag].')],
                ],
                'flavor' => clienttranslate('Its patriotism is second to none.'),
            ],
            CardKey::RelayCamera->value => [
                'name' => clienttranslate('Relay Camera'),
                'effects' => [
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('+2 [Power] if a [Crew] was prepped before this card.')],
                ],
                'flavor' => clienttranslate('Starlight, straight to the living-room couch.'),
            ],
            CardKey::GambleCharger->value => [
                'name' => clienttranslate('Gamble Charger'),
                'effects' => [
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('If this is the Nth card in your rig, +N [Power] (max 5 [Power]).')],
                ],
                'flavor' => clienttranslate('Hand on the lever, heart in the throat.'),
            ],
            CardKey::OreMixer->value => [
                'name' => clienttranslate('Ore Mixer'),
                'effects' => [
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('If the next card is not [FameChange], its [PowerChange] doesn\'t trigger and its [Fame] becomes its [Power].')],
                ],
                'flavor' => clienttranslate('All that glitters is fuel.'),
            ],
            CardKey::SolarSurveyManual->value => [
                'name' => clienttranslate('Solar Survey Manual'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('You may search for a [Solar].')],
                ],
                'flavor' => clienttranslate('We know the least about the stars next door.'),
            ],
            CardKey::VirgoClusterMap->value => [
                'name' => clienttranslate('Virgo Cluster Map'),
                'effects' => [
                    ['trigger' => Trigger::Exploring, 'text' => clienttranslate('[Virgo]: [Cost]-1.')],
                ],
                'flavor' => clienttranslate('A thousand galaxies on one sheet of vellum.'),
            ],
            CardKey::Microsatellite->value => [
                'name' => clienttranslate('Microsatellite'),
                'effects' => [
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('+1 [Power] if your rig size is no more than your left neighbor\'s.')],
                ],
                'flavor' => clienttranslate('Small enough to slip through the gaps.'),
            ],
            CardKey::TrustyJoystick->value => [
                'name' => clienttranslate('Trusty Joystick'),
                'effects' => [
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('+1 [Power] if the previous card is not [Solar], or this is your first card.')],
                ],
                'flavor' => clienttranslate('Any other grip, and it just feels wrong.'),
            ],
            CardKey::FuelOverflow->value => [
                'name' => clienttranslate('Fuel Overflow'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('Each player who has stopped: Refill 1.')],
                ],
                'flavor' => clienttranslate('Spilled fuel. Cry later, grab a rag!'),
            ],
            CardKey::CloudedTelescope->value => [
                'name' => clienttranslate('Clouded Telescope'),
                'effects' => [
                    ['trigger' => Trigger::Exploring, 'text' => clienttranslate('You can\'t explore cards in the row (except [Unknown]).')],
                ],
                'flavor' => clienttranslate('It peered in, trying to see the unseen.'),
            ],
            CardKey::BruteEngine->value => [
                'name' => clienttranslate('Brute Engine'),
                'effects' => [
                    ['trigger' => Trigger::Exploring, 'text' => clienttranslate('You can\'t explore cards of [Cost] 4 or less.')],
                ],
                'flavor' => clienttranslate('The mount screams, but the flame never stops.'),
            ],
            CardKey::ExpiringSpaceFood->value => [
                'name' => clienttranslate('Expiring Space Food'),
                'effects' => [
                    ['trigger' => Trigger::Exploring, 'text' => clienttranslate('If you go last, [Cost]+1.')],
                ],
                'flavor' => clienttranslate('Best before: sooner than you\'d like.'),
            ],
            CardKey::MemoryAlbum->value => [
                'name' => clienttranslate('Memory Album'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('Your next choice must be Draw.')],
                ],
                'flavor' => clienttranslate('Launch morning, everyone cried a little.'),
            ],
            CardKey::SafetyLock->value => [
                'name' => clienttranslate('Safety Lock'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('Your next choice must be Stop.')],
                ],
                'flavor' => clienttranslate('One press, and that\'s all, folks.'),
            ],
            CardKey::NuclearBooster->value => [
                'name' => clienttranslate('Nuclear Booster'),
                'effects' => [
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('The previous card\'s [Power] becomes 0, and its [PowerChange] is negated.')],
                ],
                'flavor' => clienttranslate('The lower stage exists to burn out.'),
            ],
            CardKey::UnbreakableMirror->value => [
                'name' => clienttranslate('Unbreakable Mirror'),
                'effects' => [
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('+[Power] equal to the previous card\'s [Power] (with [PowerChange]; max 4).')],
                ],
                'flavor' => clienttranslate('The hammer gave up first.'),
            ],
            CardKey::PedalGenerator->value => [
                'name' => clienttranslate('Pedal Generator'),
                'effects' => [
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('+1 [Power] per [Earth] in your rig (max 3 [Power]).')],
                    ['trigger' => Trigger::FameChange, 'text' => clienttranslate('+1 [Fame] per 2 [Earth] you own.')],
                ],
                'flavor' => clienttranslate('No pain, no light.'),
            ],
            CardKey::SolarArray->value => [
                'name' => clienttranslate('Solar Array'),
                'effects' => [
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('+1 [Power] per [Solar] in your rig (max 2 [Power]).')],
                    ['trigger' => Trigger::FameChange, 'text' => clienttranslate('+1 [Fame] per 2 [Solar] you own.')],
                ],
                'flavor' => clienttranslate('Make hay while the Sun shines.'),
            ],
            CardKey::DustVacuum->value => [
                'name' => clienttranslate('Dust Vacuum'),
                'effects' => [
                    ['trigger' => Trigger::Gain, 'text' => clienttranslate('Gain 1 card of [Cost] 4 or less.')],
                ],
                'flavor' => clienttranslate('Sift enough dust and you strike gold.'),
            ],
            CardKey::MilkyWaySurveyManual->value => [
                'name' => clienttranslate('Milky Way Survey Manual'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('You may search for a [MilkyWay].')],
                ],
                'flavor' => clienttranslate('If lost, read the spiral from outside in.'),
            ],
            CardKey::PocketWormhole->value => [
                'name' => clienttranslate('Pocket Wormhole'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('You may swap your top card with a card of the same [Cost] in the row.')],
                ],
                'flavor' => clienttranslate('A pocket-sized shortcut to the other side.'),
            ],
            CardKey::FluffyBed->value => [
                'name' => clienttranslate('Fluffy Bed'),
                'effects' => [
                    ['trigger' => Trigger::Exploring, 'text' => clienttranslate('If this is the last card you prepped, [Cost]-1.')],
                ],
                'flavor' => clienttranslate('Early to bed, late to rise, and still the wisest crew aboard.'),
            ],
            CardKey::RoughMap->value => [
                'name' => clienttranslate('Rough Map'),
                'effects' => [
                    ['trigger' => Trigger::Exploring, 'text' => clienttranslate('If you go first, [Cost]-1.')],
                ],
                'flavor' => clienttranslate('Sort out the details when you get there.'),
            ],
            CardKey::SignalJammer->value => [
                'name' => clienttranslate('Signal Jammer'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('For this draw, everyone triggers only the [OnDraw] of [Virgo].')],
                ],
                'flavor' => clienttranslate('For now, only our frequency gets through.'),
            ],
            CardKey::PioneersBeacon->value => [
                'name' => clienttranslate('Pioneer\'s Beacon'),
                'effects' => [
                    ['trigger' => Trigger::Gain, 'text' => clienttranslate('On return, after shuffling, put this card on top of your deck.')],
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('+1 [Power] if this is your first card.')],
                ],
                'flavor' => clienttranslate('The first to walk this way left a light.'),
            ],
            CardKey::PurificationWand->value => [
                'name' => clienttranslate('Purification Wand'),
                'effects' => [
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('+1 [Power] if you hold the [Amulet].')],
                    ['trigger' => Trigger::FameChange, 'text' => clienttranslate('+1 [Fame] if you hold the [Amulet].')],
                ],
                'flavor' => clienttranslate('Cleanse the stain, and the route runs clear.'),
            ],
            CardKey::UpgradePatch->value => [
                'name' => clienttranslate('Upgrade Patch'),
                'effects' => [
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('+1 [Power] if the previous card is [Solar]/[MilkyWay].')],
                    ['trigger' => Trigger::FameChange, 'text' => clienttranslate('+1 [Fame] per pair of [Solar] and [MilkyWay] you own.')],
                ],
                'flavor' => clienttranslate('New wisdom for an old ship.'),
            ],
            CardKey::RunawayTeleportPod->value => [
                'name' => clienttranslate('Runaway Teleport Pod'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('Other players may redraw the card they drew on this draw.')],
                ],
                'flavor' => clienttranslate('One bad apple spoils the schedule.'),
            ],
            CardKey::KnowledgeDatabase->value => [
                'name' => clienttranslate('Knowledge Database'),
                'effects' => [
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('+1 [Power] per card in your rig (max 5 [Power]).')],
                ],
                'flavor' => clienttranslate('To err is human. To archive it, divine.'),
            ],
            CardKey::UpgradeParts->value => [
                'name' => clienttranslate('Upgrade Parts'),
                'effects' => [
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('+1 [Power] per affiliation type in your rig (max 3 [Power]).')],
                    ['trigger' => Trigger::FameChange, 'text' => clienttranslate('+1 [Fame] per 2 affiliation types you own.')],
                ],
                'flavor' => clienttranslate('If it plugs in, it runs.'),
            ],
            CardKey::MysteryPart->value => [
                'name' => clienttranslate('Mystery Part'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('Draw 1 card beside this. Add its [Power], [Fame], effects, and affiliations.')],
                ],
                'flavor' => clienttranslate('The manual is 30,000 light-years away.'),
            ],
            CardKey::MapToGlory->value => [
                'name' => clienttranslate('Map to Glory'),
                'effects' => [
                    ['trigger' => Trigger::Exploring, 'text' => clienttranslate('[Unknown]: [Cost]-2.')],
                ],
                'flavor' => clienttranslate('X marks a spot no one has seen.'),
            ],
            CardKey::GravityInverter->value => [
                'name' => clienttranslate('Gravity Inverter'),
                'effects' => [
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('Every card in your rig without [PowerChange] uses its [Fame] as its [Power].')],
                ],
                'flavor' => clienttranslate('What goes up must come down. Usually.'),
            ],
            CardKey::TimeStopper->value => [
                'name' => clienttranslate('Time Stopper'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('Make your next choice after the other players.')],
                ],
                'flavor' => clienttranslate('Sorry. We\'re on different clocks.'),
            ],
            CardKey::CosmicSurveyManual->value => [
                'name' => clienttranslate('Cosmic Survey Manual'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('You may search for any 1 card.')],
                ],
                'flavor' => clienttranslate('The final page is the missing piece.'),
            ],
            CardKey::ZeusMaterial->value => [
                'name' => clienttranslate('Zeus Material'),
                'effects' => [],
                'flavor' => clienttranslate('Each of the five colors came from another sky.'),
            ],
            CardKey::ScalesOfFate->value => [
                'name' => clienttranslate('Scales of Fate'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('Look at your top 2 cards. Put 1 on top and the other on the bottom.')],
                ],
                'flavor' => clienttranslate('Light and dark never weigh quite the same.'),
            ],
            CardKey::SuperflareTrigger->value => [
                'name' => clienttranslate('Superflare Trigger'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('On this draw, other players\' [OnDraw] don\'t trigger.')],
                ],
                'flavor' => clienttranslate('In the flash, every gauge goes blind.'),
            ],
            CardKey::BigBangSeed->value => [
                'name' => clienttranslate('Big Bang Seed'),
                'effects' => [
                    ['trigger' => Trigger::Draw, 'text' => clienttranslate('Everyone\'s next choice is Draw (even players who stopped).')],
                ],
                'flavor' => clienttranslate('Once it sprouts, there\'s no talking it down.'),
            ],
            CardKey::BlackHoleGenerator->value => [
                'name' => clienttranslate('Black Hole Generator'),
                'effects' => [
                    ['trigger' => Trigger::Gain, 'text' => clienttranslate('Banish up to 2 of your cards.')],
                ],
                'flavor' => clienttranslate('Out of sight, out of mind, out of the universe.'),
            ],
            CardKey::Unknown->value => [
                'name' => clienttranslate('Unknown'),
                'effects' => [],
                'flavor' => clienttranslate('No one has decided what to call it.'),
            ],
            CardKey::SafeVoyageCharm->value => [
                'name' => clienttranslate('Safe Voyage Charm'),
                'effects' => [
                    ['trigger' => Trigger::PowerChange, 'text' => clienttranslate('+1 [Power] from round 2 on.')],
                ],
                'flavor' => clienttranslate('The blessing kicks in once you know the road.'),
            ],
            CardKey::WardCharm->value => [
                'name' => clienttranslate('Ward Charm'),
                'effects' => [
                    ['trigger' => Trigger::Gain, 'text' => clienttranslate('You may banish 1 card in your rig.')],
                ],
                'flavor' => clienttranslate('Leave the bad things right here.'),
            ],
        ];
    }

    /**
     * カード番号（typeId を 3 桁にした文字列）で引く。
     *
     * @return array{name: string, effects: list<array{trigger: Trigger, text: string}>, flavor?: string, flavors?: list<string>}|null
     */
    public static function get(string $cardNo): ?array
    {
        $key = CardKey::tryFromTypeId((int) $cardNo);
        return $key === null ? null : (self::all()[$key->value] ?? null);
    }
}
