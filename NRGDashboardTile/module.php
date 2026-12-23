<?php

declare(strict_types=1);

// GUID    : {6B2F8C41-9E3A-4D6B-8F1C-5A7D9E2B4C61}
// Verbund : NRG-Stack (DG65) - siehe https://github.com/DG65/NRGEMS/blob/main/SUITE.md
//
// Phase 1: automatische Geräte-Discovery über die *_GetFunctions-Verträge
// des Verbunds. Kein Hardcoding von Variablen-IDs - genau das Problem, das
// dieses Modul lösen soll (feste IPS View-Verknüpfungen brechen beim
// Löschen der referenzierten Instanz). Keine Darstellung in dieser Phase,
// nur die Erfassung und Normalisierung der Geräteliste.

// Partnermodul-GUIDs (für automatische Discovery). Kein Modul setzt ein
// anderes voraus - jeder Aufruf steht hinter function_exists().
define('NRGDASH_GUID_INVERTERHUB',    '{BBE2C593-1A91-426D-A714-29A9C7E87589}');
define('NRGDASH_GUID_INVERTERHUBMON', '{7B1F9A34-6C52-4E8D-9A1B-4F3E2D7C6A19}');
define('NRGDASH_GUID_INVERTERHUBTILE', '{9A2E5C7F-3B1D-4A6E-8C9F-2D5B7E1A4C8F}');
define('NRGDASH_GUID_METERHUB',       '{BAB8E05C-9150-43B9-9F2B-E5215FA54F0A}');
define('NRGDASH_GUID_METERHUBV',      '{ADF18291-2E60-4354-92F5-B96863C127C8}');
define('NRGDASH_GUID_METERHUBE',      '{D9F12FFD-BA63-4A91-B1DE-B1CFCB118B6D}');
define('NRGDASH_GUID_CHARGERHUB',     '{9256C34E-5CFD-4F37-8BFE-E65390EBB37C}');
define('NRGDASH_GUID_OCPPHUB',        '{81D3E328-9E12-43A9-825A-F7888530868C}');
define('NRGDASH_GUID_HEISHAMON',      '{1919151A-3C0F-4C09-B906-291638EC1469}');
// Weitere Waermepumpen-Quellen (25.09.2026, Forum-Fund ArMu/Lütfü: WPBsbLan
// lieferte korrekte Werte, tauchte aber in der Tile nicht auf) - die Tile
// kannte bisher NUR HeishaMon als Waermepumpen-Quelle (discoverHeishaMon()),
// nicht den vollen Verbund-Kreis wie WPMonitor/HeatSchema (dort
// HEATPUMP_SOURCES). Dieselben 4 GUIDs 1:1 uebernommen.
define('NRGDASH_GUID_WPHUB',          '{5BE429EA-3AAD-4A8B-85DE-5778CCA2E6BC}');
define('NRGDASH_GUID_WPMODBUSHUB',    '{E878B4D4-8E98-4E89-AE21-8636262EBC55}');
define('NRGDASH_GUID_WPMODBUSGW',     '{70FBAC61-A1C0-47B7-8B56-BE047F7C0C6B}');
define('NRGDASH_GUID_SAMSUNGEHS',     '{D2B2A1E8-2F94-426C-8761-505A2F226977}');
define('NRGDASH_GUID_WPBSBLAN',       '{D077685F-50BF-4678-A42A-0A33CDEF8C89}');
define('NRGDASH_GUID_WPEEBUSHUB',     '{731C4932-48B3-4360-BFED-1CA034978BCB}');
define('NRGDASH_GUID_CHARGEREEBUSHUB', '{45A53474-81B3-4A59-BDD9-B0C3CCBFE6BF}');
define('NRGDASH_GUID_TESSIE',         '{3F1F7E31-8BA0-4B8F-9B62-47DAD7A0B6C9}');
define('NRGDASH_GUID_TIBBERGRIDREWARD', '{E92F62F4-88A6-4C6E-9F0D-E76C3B1C9A01}');
define('NRGDASH_GUID_EMS',            '{31C61A7B-28C4-4F97-9651-1A64B3469E3C}');
define('NRGDASH_GUID_STROMGEDACHT',   '{D5A8C3A1-2222-4A55-8888-123456789003}');
define('NRGDASH_GUID_PVPROGNOSE',     '{257DD4E8-9705-462E-89FC-56D0A1038353}');
define('NRGDASH_GUID_LASTPROGNOSE',   '{DC5AD508-507F-40EA-8630-0959AED83050}');
// Schwester-Kachel im selben Repo (NRGDashboardPVMonitor) - fuer den
// IrradianceID-Rueckfall (Dietmar, 29.07.2026: "Einstrahlungswerte nicht
// mehr als einmal irgendwo eintragen").
define('NRGDASH_GUID_MONITOR',        '{E1A674D1-F48F-492D-B172-F8B9390BFEB3}');

require_once __DIR__ . '/../libs/ModuleBase.php';
require_once __DIR__ . '/../libs/ForeignDiscovery.php';
require_once __DIR__ . '/../libs/FormStatus.php';
require_once __DIR__ . '/../libs/NRGDASH_Text.php';
require_once __DIR__ . '/../libs/FormLayout.php';
require_once __DIR__ . '/../libs/Push.php';

class NRGDashboardTile extends IPSModule
{
    use NRGDashModuleBase;
    use NRGDashForeignDiscovery;
    use NRGDashFormStatus;
    use NRGDashPush;
    use NRGDashFormLayout;

    private const HOOK_PATH = '/hook/nrgdashtile';
    private const FN_PREFIX = 'NRGDASH_';

    /**
     * Wählbare Fachpanels für „Formular: Aufbau“: Panel-name aus form.json => stabiler Schlüssel (SUITE.md 3a).
     * Gefunden werden die Panels über ihren Namen, nie über die (übersetzte) Caption; die Schlüssel stehen so in der Property FormLayout.
     */
    private const FORM_LAYOUT_PANELS = ['PanelDevices' => 'devices', 'PanelManual' => 'manual', 'PanelConsumers' => 'consumers', 'PanelVehicles' => 'vehicles', 'PanelHealth' => 'health', 'PanelStyle' => 'style'];

    /**
     * Texte der Kachel (module.html): englische Quelltexte, die dort mit tr('...') benutzt werden. PHP liefert die
     * Übersetzungen als Tabelle (window.NRGDASH_TEXTS), siehe NRGDASH_Text::kachelHtml(); der Prüfstand vergleicht diese Liste
     * mit module.html und locale.json.
     */
    private const TILE_TEXTS = [
        'Number format 1,234.5',
        'en-US',
        'Show introduction tour',
        'Rearrange nodes by dragging',
        'Self-sufficiency and self-consumption rate',
        'Self-sufficiency &amp; self-consumption',
        'Self-sufficiency',
        'Self-consumption',
        'Grid',
        'Battery',
        '◄ Swipe the table left/right ►',
        'Self-sufficiency: share of house consumption without grid import. Self-consumption rate: share of PV generation that was not fed in.',
        'back',
        'House',
        'No devices found.',
        'In the instance settings, click “Search devices now” and check whether partner modules (e.g. InverterHub, MeterHub) are set up.',
        'Device details',
        'Back',
        'Next',
        '✓ Understood, do not show again',
        'Wallbox',
        'Heat pump',
        'Air conditioning',
        'Pool heat pump',
        'Pool pump',
        'Sauna',
        'Hot water',
        'Tumble dryer',
        'Washing machine',
        'Dishwasher',
        'Oven',
        'Stove',
        'Fridge/freezer',
        'Kitchen',
        'Heating',
        'Ventilation',
        'Lighting',
        'Server / network',
        'Workshop',
        'Garage',
        'Consumer',
        'Details of “%s” (short) · nest (long press)',
        'Open details of “%s”',
        'not updated yet',
        'updated %s',
        'updated %s (outdated)',
        'unremarkable',
        'conspicuous',
        'critical',
        '%s / %s expected',
        'String %s: %s',
        '%s (limit %s %s)',
        'More than just another energy flow tile',
        'This tile remembers what was going on yesterday at the same time, calculates with your real electricity prices instead of a flat value, warns directly at the affected device - and grows automatically from 3 to 50+ consumers without the nodes becoming unreadably small. 17 short steps, repeatable at any time via “Show introduction tour again” in the console.',
        'Details for every device',
        'A short click/press on a node or the center pill always opens its complete, tile-filling detail page - generated fully automatically from the existing device contracts, no device type is hard-wired for it. If you press and hold longer instead, until the yellow ring is completely full: on a group node (meter badge) it then turns green with a small success animation (e.g. spark shower) and opens one level deeper, on the center pill likewise and goes one level back - if it cannot go further in that direction, one of the blocked animations plays instead (e.g. head shake). You set both kinds of animation yourself behind the double arrow.',
        'Complete table of measured values',
        'The detail page shows all available electrical values in automatically grouped tables - e.g. per phase (L1-L3) for meters, per MPPT string under solar or per battery tower in multi-block systems.',
        'Real cost savings',
        'The savings calculation on the detail page uses real electricity prices (Tibber Grid Rewards, otherwise automatically the BDEW household average) and breaks them down by grid fee, dynamic tariff and grid reward revenue - instead of a single flat value.',
        'Battery fill level',
        'The battery node additionally fills up like a glass - rising from the bottom, inside the node\'s circle - in addition to the exact percentage in the icon.',
        'Diagnostic warning symbol',
        'A red or yellow triangle appears directly at a node as soon as a diagnosis there becomes conspicuous or critical - before, only in the separate, easily overlooked diagnostics badge at the bottom right.',
        'Comparison with yesterday',
        'The dashed “ghost ring” around each node compares the current power with the value from yesterday at the same time - larger than the fixed ring means: more flowed yesterday, smaller: less.',
        'PV forecast progress',
        'If a PV forecast instance is installed, the solar node carries a progress ring: how much of today\'s forecast yield has already been reached.',
        'Electricity price at the grid node',
        'With a price source installed, the grid node shows a small sparkline of the daily price curve and switches every few seconds between watts and the pure ct/kWh price - import price or feed-in tariff, depending on the flow direction.',
        'Self-sufficiency & self-consumption',
        'The ring at the top left shows two key figures at a glance: in green on the outside today\'s self-sufficiency (share of consumption without grid import), in blue on the inside the self-consumption rate (share of PV generation that was not fed in). A click opens a table with both values for day, month, year and total - like the diagnostics panel, it closes again by itself after 30 seconds.',
        'Flow thickness & daily peak',
        'The connection lines get thicker with the flowing power, not just animated faster - and carry a small cross mark at the position of today\'s daily peak.',
        'Grid traffic light background',
        'If a StromGedacht instance is installed, a very subtle colour gradient in the background tints the current grid traffic light level.',
        'Vehicle detection',
        'At wallboxes, a plugged-in Tesla vehicle is detected automatically via Tessie - name and state of charge appear directly at the node, without manual assignment.',
        'Chip shape with many consumers',
        'From a larger number of consumer nodes on, the house node automatically switches from the circle to a “chip” shape (a pill with straight sides) - so the individual nodes stay at a sensible size even with a very large number of devices.',
        'Virtual meters - the quiet strength of MeterHub',
        'MeterHub is the module you never see - here it becomes visible what it does: any meters and sockets can be combined into virtual meters (sums, subtractions, even percentage splits like 60/40 between two parties), and virtual meters can be chained again into new ones - device → room → floor → house. MeterHub supplies this hierarchy through an open contract, the dashboard creates no groups of its own.',
        'Drilling down: level by level',
        'A node with a meter badge is such a group meter: pressed and held (until the ring turns green), it becomes the center pill and its members arrange themselves around it - with all functions of this view, to any depth. Going back works the same way with a long press on the pill itself. Subtracted members are marked dashed with a minus.',
        'Your own display settings',
        'Whether inactive nodes are hidden or shown, and how strongly lightning arcs/glow are coupled to power, you set yourself: pull the tile open via the double-arrow icon (full-screen toggle) - the matching switches/sliders appear there.',
        'no rating',
        'Calculated: solar − grid + battery (total consumption of the house, including via the backup output)',
        'Balance',
        'Member',
        '×%s combo',
        'Time\'s up!',
        '%s points – new record!',
        '%s points',
        'High scores',
        'Your rank: %s',
        'Tap to close',
        'Tap a figure – 1 minute hunt!',
        'Last round: %s  ·  Record: %s',
        'Rehearsal: ',
        'Happy New Year %s!',
        '%s days left until %s',
        '%s h %s min left until %s',
        '%s until %s',
        '🔈 Sound: tap',
        'NRGDashboard: message is not JSON, ignored. Start:',
        'Grid operator',
        'Daily plan',
        'User',
        '(source: %s)',
        'Open details of “House” (short press)',
        'Day',
        'Month',
        'Year',
        'Total',
        'Today: self-sufficiency %s · self-consumption %s - click for all periods',
        'unknown',
        'Loading …',
        'Consumption',
        'Import',
        'Feed-in',
        'Charging',
        'Discharging',
        'Grid traffic light: %s',
        'Source: %s',
    ];

    /**
     * Texte der Detailseite (detail.html): englische Quelltexte, die dort mit tr('...') benutzt werden; wie TILE_TEXTS als Tabelle
     * window.NRGDASH_TEXTS in die Seite eingesetzt (siehe NRGDASH_Text::kachelHtml()).
     */
    private const DETAIL_TEXTS = [
        'Number format 1,234.5',
        'en-US',
        'Device details',
        'Close',
        'Charging enable',
        'Current limit',
        '▶ Start charging',
        '■ Stop charging',
        '⚡ Fully charge today (override)',
        'Switch',
        'Charging session',
        'Control &amp; plan',
        'Charging sessions (last 7 days)',
        'Cascaded meters',
        'Current values',
        'Power',
        'Today',
        'Energy per day',
        'Approximation: integrated from the daily average of the power (no energy counter in the device\'s contract).',
        'Phases',
        'MPPT strings',
        'String %s',
        'Battery blocks',
        'Block %s',
        'There is no archive data for this day yet.',
        'There is no archive data for the power of this device, the variable is not archived. In the tile\'s configuration you can switch archiving on with “Enable archiving of device power values”.',
        'M/D',
        'No charging session found in the last 7 days.',
        'MM/DD',
        'Session',
        'Energy',
        'from the grid',
        'Cost',
        'Ø grid price',
        'Own power',
        'lost feed-in tariff',
        'running',
        'The wallbox meter reports %s - the calculated energy deviates strongly (measurement error in the archive?)',
        'No price was available for part of the session',
        'of which from the battery',
        'Cost = grid share per quarter-hour × import price valid then (%s)',
        'plus battery share × cost basis of the stored power (from the EMS)',
        '. Grid and battery share are distributed proportionally across all consumers of the house, solar power counts as 0 €.',
        '“Lost feed-in tariff”: what the directly used solar power would have earned if fed in.',
        'The battery\'s cost basis has not settled yet (the initial stock counts as solar power until the battery has been fully cycled once) – until then the battery share tends to be valued too cheaply.',
        '🔋 No cost basis is available for part of the battery power (e.g. before its introduction in the EMS) – this share counts as 0 €, although it is not free after grid charging.',
        '⚠️ Values uncertain: in at least one session the energy calculated from the charging power deviates strongly from the wallbox meter (meter value in the symbol\'s tooltip). Costs and shares of this session are based on the calculated energy.',
        'Grid data was missing for part of a session – as a precaution this share is counted entirely as grid import.',
        'Controller',
        'no other controller',
        'Tibber Smart Charging controls this wallbox, EMS settings have no effect.',
        'EMS only observes this wallbox.',
        'The EMS does not control this wallbox.',
        'The settings below are locked because they would have no effect.',
        'This wallbox is currently not controlled by the EMS (controller: %s). The settings below apply to the EMS.',
        'Charging mode',
        'Charging target',
        'less',
        'more',
        'off',
        'Apply',
        'Deadline',
        'no charging target',
        'Weekly deadline',
        'Active: from the next plug-in on, the next deadline from now on applies.',
        'No deadline entered yet – the uniform deadline above applies.',
        'Empty time = no deadline on that day. Charging target 0 = uniform charging target (%s).',
        'Day %s',
        'Apply Monday to:',
        'all days',
        'weekdays',
        'weekend',
        'Save weekly deadline',
        'Actions',
        'Sending …',
        'Switched. The display of controller and plan updates at the next read cycle of the wallbox, this may take a moment.',
        'Sent. The EMS recalculates, the plan appears in a few seconds.',
        'Failed.',
        'No connection.',
        'Save weekly deadline? It applies from the next plug-in on, the EMS reloads for it.',
        'Weekly deadline saved. The EMS reloads, the plan updates in a few seconds.',
        'The weekly deadline has been changed in the meantime – please reload and enter it again.',
        'Not saved.',
        'Switch control authority to “%s”? This decides who controls this wallbox (the EMS only charges if it has the authority).',
        'Set charging mode to “Off”? The EMS will then no longer charge this wallbox.',
        'Charge this wallbox for one hour now? This overrides the EMS plan.',
        'Control',
        '(since %s)',
        '⚡ Grid Rewards',
        'Plan',
        'State',
        'Error',
        'No information from the charge point.',
        'Current charging session',
        'Last charging session',
        'Status',
        'Is charging',
        'Not charging',
        'Connected at',
        'Unplugged at',
        'still plugged in',
        'Start of charging',
        'End of charging',
        'still running',
        'Charging time',
        'Energy charged',
        'Charging power now',
        'Boost',
        'Boost active',
        'Full power',
        'Connected/unplugged from the change of the plug status (accuracy = read interval of the wallbox).',
        'Times derived from the charging power (pauses of up to 30 minutes belong to the session), not from the plug status of the wallbox.',
        '“Full power” switches the charging enable on and sets the current limit to the maximum; go back with the current limit slider.',
        'No charging in the last 7 days.',
        'Data could not be loaded.',
        'As of: %s',
        'half power',
        'partially on',
        'on',
        'On',
        'Off',
        'Sending command …',
        'Action failed.',
        'Command sent ✓',
        'Action failed (no connection).',
        'Command sent, checking wallbox …',
        'Rejected: %s',
        'Command sent, but the wallbox is not charging yet - possibly rejected (see the system log of the partner module).',
        'Command accepted ✓',
        'Sum',
        'Individual',
        'Stacked',
        'Total',
        'Not shown: %d more members.',
        'Implausible counter value on %s - recalculated from the power.',
    ];

    // Kategorien für die spätere Anordnung (Erzeugung -> Speicher ->
    // Verteilung -> Verbraucher), siehe Phase 2. functionCategory() ordnet
    // jeden gefundenen function-Wert einer dieser vier Kategorien zu.
    private const CATEGORY_ORDER = ['erzeugung', 'speicher', 'verteilung', 'verbraucher'];

    // Darstellungs-Einstellungen 1:1 aus InverterHubTile übernommen (gleiche
    // Namen/Defaults/Wertebereiche - Dietmars Anspruch war volle Parität zur
    // InverterHub-Konfiguration, nicht eine reduzierte Fassung). Die
    // Renderings-Engine in module.html ist dieselbe, diese Einstellungen
    // greifen dort identisch (--font/--trans CSS-Variablen, FLOW_REF_W).
    private const DEF_BACKGROUND = -1;
    private const DEF_FONT       = 'system';
    private const DEF_TRANSITION = 800;
    private const DEF_FLOWREF    = 10000;
    // 12.09.2026: Obergrenze 100 kW reichte fuer den Solarpark (mehrere MW)
    // nicht - Hoechsttempo war dort schon bei jeder Leistung erreicht.
    private const MAX_FLOWREF    = 100000000;
    // lastSeenAt aelter als das = veraltete Messung (13.09.2026, grosszuegig,
    // OCPP-Wallboxen melden im Leerlauf teils nur alle paar Minuten).
    private const STALE_AFTER_SEC = 300;
    private const DEF_MATCH_TOLERANCE = 300;

    // Formular-Konvention des Verbunds (SUITE.md "Einheitliche Formular-
    // Optik", Referenz InverterHub) - "Was ist Neu"/Doku/Forum-Hinweis.
    // Pflege-Pflicht bei jedem Fix/Update: pruefen, ob etwas ins News-Panel
    // gehoert (Ergebnis darf "nichts Relevantes" sein, aber die Pruefung ist
    // Pflicht). Kein Forum-Thread vorhanden (Modul noch nicht veroeffentlicht)
    // - Hinweis zeigt vorerst auf GitHub, Muster: ChargerHub vor Forum-Post.
    // Versionsweise statt EINER flachen Liste (Dietmar, 23.09.2026: "nur die
    // Neuerungen zwischen der zuletzt verwendeten und der nun installierten
    // Version anzeigen") - newsBanner() zeigt jeden Schluessel-Eintrag, dessen
    // Version NEUER ist als das zuletzt bestaetigte Attribut SeenNews (siehe
    // dort), gruppiert nach Version. Die alte, ueber viele Releases gewachsene
    // Liste bleibt als EIN Eintrag unter ihrer letzten Vergabe ('0.9.33')
    // erhalten statt sie nachtraeglich (und unzuverlaessig) pro Zeile einer
    // Version zuzuordnen - neue Eintraege ab jetzt bekommen ihre EIGENE
    // Versionsnummer als Schluessel.
    private const NEWS_VERSIONS = [
        '0.10.6' => [
            '⚡ New (forum request, thank you!): if Tibber Grid Rewards are at work on the wallbox, the wallbox node in the energy flow shows a small green lightning circle at the top left, and the detail page shows the line “Grid Rewards” under “Control” with vehicle, reason and start. Requirement: a Tibber Grid Rewards module. The assignment is cautious: first wallboxes whose controller is Tibber, otherwise the one that is currently charging; with several candidates there is no note.'
        ],
        '0.10.5' => [
            '🪟 New: “Form: layout” at the very bottom of the form - choose for each section whether it is expanded, collapsed or hidden when opened, and at which position it appears (applies after “Apply changes” the next time the form is opened; hidden sections keep working).'
        ],
        '0.9.33' => [
        'Feedback panel now exactly as in MeterHub: a dedicated "To the forum thread" button instead of a plain link text.',
        '💬 The Symcon forum thread is now live - the previous GitHub note in the feedback panel now points there.',
        '🧡 New: "About this module" (license/donation note) at the very bottom of the form; the forum/GitHub note is now a panel of its own that can be dismissed, instead of a plain line.',
        '👋 New: a "What is this module for?" panel at the very top of the form briefly explains what NRGDashboard does and what it is good for - meant for first contact, can be dismissed once.',
        'Fix: grid meters from MeterHub were read with the wrong sign - MeterHub counts "+ = import", the energy flow "+ = feed-in". Import and feed-in (including cost/revenue, daily balance and previous-day value) therefore appeared swapped, unless the meter happened to be turned against the MeterHub convention with "Invert power". The tile now converts MeterHub grid values like the PV monitoring does; an InverterHub substitute source keeps its own sign. If you had set "Invert power" on the MeterHub grid meter only as a compensation, you must now switch it off.',
        'New: in the cost display the grid node now distinguishes import and feed-in - import appears as cost ("−x,xx €/h") at the current electricity price, feed-in as revenue ("+x,xx €/h") at the feed-in tariff. The tariff is entered in the form under "Feed-in tariff" in ct/kWh; without an entry the node simply shows the power when feeding in (previously feed-in was wrongly shown as cost at the import price).',
        'Fix: if there was more than one Tibber Grid Rewards instance (e.g. an additional, switched-off demo instance), the tile did not find Tibber automatically - the grid node then showed no current electricity price and never switched to the cost display. It is now enough that exactly one of them is active.',
        'Fix: a group meter (e.g. "Heating / cooling" made of heat pump + air conditioning) could be folded as a "duplicate measurement" under a single meter of the same function and disappeared - especially at night, when both were close to 0 W. Group meters no longer take part in duplicate-measurement detection at all; a sum is never the same measurement as a single meter.',
        'Fix: on tablets the long press (nest/unnest) selected the power value as text or opened the magnifier or context menu - text selection and context menu are now suppressed in the tile.',
        'New: unnesting is now visibly the counterpart of nesting - the same hold gesture on the center pill, but the fill ring grows counter-clockwise instead of clockwise. On level 1 (no way back) it stays as before.',
        'Fix: a grid group meter (e.g. "Solar park 1 + 2" over two grid connection points) was attached as a substitute source under one of its own grid connection points instead of becoming the grid node itself - the grid node merging ran before the group resolution. Group meters are now resolved first and their members hidden; only then are the remaining grid meters merged into one grid node.',
        'Fix: inverters (PV) that are part of a PV group meter (e.g. 24 inverters in "Transformer 4.1") still stood individually on level 1 next to their group meter - core nodes (PV/battery/grid/house) were exempt from the level-1 cleanup across the board. They are now hidden as soon as the group meter carries the same function; a grid or PV node in a consumer group meter stays as before.',
        'Fix: nodes could be clicked far beyond their visible circle - the (also invisible) glow around each node accepted clicks and covered switches and nodes of the neighbours (e.g. the switch of "Side room" opened the detail page of "Shed"). Only the visible circle including its badges is clickable now.',
        'New: nodes with a switch (e.g. lights via MeterHub switch groups) count as active when the switch is on - no longer only from 20 W. Without a switch, the threshold is now 5 W instead of 20 W, so even low-power LED lighting appears active, but the standby consumption of the actuators (~1 W) does not. A nested group pill is active as soon as one of its members is active.',
        'Fix: a wide center pill (from 9 nodes) shrank uniformly like a circular node when inactive - at the semicircles considerably more than at the top/bottom. The distance to the spokes and nodes was visibly larger at the sides, and the spokes no longer pointed at the cap centers. The pill now keeps its size and is only darkened when inactive.',
        'Fix: when nesting, the center pill now carries the symbol of the group node (e.g. a light bulb for "Light GF") instead of always the house; back on level 1 the house appears again.',
        'New: members without a name of their own in MeterHub are now named after the instance under which their power variable lies (e.g. the name of the actuator), instead of "Member 1, 2, …".',
        'Fix: a group node from level 2 on (e.g. "Light GF" inside "Light total") showed the "›" badge instead of the number of its sub-meters - the member count is now supplied on every level; the "›" remains only for group nodes with a truly unknown count.',
        'Fix: there is now exactly ONE grid node in the energy flow. When several grid meters stood side by side (e.g. a real-time meter and a billing meter that archives with a delay), the electricity price hung on the first one found - in this case on the delayed billing meter at 0 W, and the center-pill balance calculated with it instead of with the real grid exchange. Now the most real-time capable meter survives as the grid node (with price, balance and savings), the others are attached to it as a fallback or secondary source and listed on its detail page. In addition, price, balance, PV savings and house load estimate now use the same selection (before: three places used the first, one the last grid meter).',
        'Fix: hidden devices reappeared after a rename at the source ("although I have deactivated it several times, it keeps being activated again") - the hide key contained the label. It is now based on the power variable; existing hide entries are taken over automatically, nothing has to be deselected again.',
        'Fix: a group meter and its own members stood together on level 1 (example: "Light total" next to "Light GF" and "Light UF") as soon as the members had kept their own dashboard assignment - the lighting was thereby counted twice in the visible outflows. Roots that are a positive member of another group node are now hidden on level 1 and reachable only by drilling down. Subtracted members (negative factor, e.g. wallboxes in "House consumption without wallboxes") remain nodes of their own.',
        'Portal iris visually revised (Dietmar: "that is how it should look" with a reference to a glossy camera-lens image) - the blades now carry the same dark glossy metal gradient as the house/node coin itself instead of flat green areas, plus a glass highlight in the middle that shimmers through the closing blades like on a real lens.',
        'Second refinement after closer testing (Dietmar: "research how a camera iris really works"): the portal iris now consists of real, overlapping blades that turn towards the center around an off-center pivot like a real camera aperture, instead of a single ring. Circular waves now really grow outwards from the center like a stone in water, instead of just fading. Head shake and little pile now act directly on the real node or the real center pill itself (the node actually turns around the vertical axis or visibly squashes downwards) instead of on an additional copy in front of it. Dizzy stars slowed down once more.',
        'Refinement of the level-change animations after the first test: the spark shower is now larger and more intense (more, larger, farther-flying sparks); the previous iris diaphragm was barely visible - "portal iris" now shows a strong, segmented diaphragm ring; "ping pulse" gave way to "circular waves" (several time-shifted rings like a stone in water). In the blocked case: "head shake" now visibly turns the node/pill surface back and forth around the vertical center axis (previously invisible); dizzy stars run noticeably slower; "soap bubble" gave way to "little pile" (the surface visibly squashes downwards and dissolves).',
        'New: the prohibition sign from 0.9.10 is gone again ("I do not like it at all") - instead, there are now 3 selectable animations for each level-change direction plus "random" (behind the double arrow): if the level really changes, a spark shower (default), an iris diaphragm/vortex or a ping pulse plays as you choose; if it cannot go further, instead of a prohibition sign now a head shake, dizzy stars or a bursting soap bubble.',
        'New: a long press that leads nowhere (leaf node without members, or the center pill on level 1 without a level above) now shows a real prohibition sign instead of a brief red flash - the ring gets thicker and gets a diagonal bar, holds for a second and then visibly disintegrates into ash (grey, fading out). Clearly signals: no further here, you stay on the same level.',
        'New: all controls for the animation now sit together behind the double arrow at the top right (pull the tile open in the WebFront) - "transition time active/inactive", "flow speed" and the "automatic demo run" moved there from the console. A running automatic demo run can thus be stopped directly in the WebFront, without console access.',
        'Fix: the "isolated demo mode" did not even try an existing real Tibber instance for the electricity price sparkline - if it runs on the same Symcon as the demo tile (the usual case), the real prices are now used first, as with any other instance; only without any real source (neither Tibber nor sufficient BDEW history) does the demo fall back to a synthetic approximation curve.',
        'Fix: the electricity price sparkline at the grid node was invisible in "isolated demo mode" - without a real Tibber instance the BDEW approximation provided at most a single slot per day, but the sparkline only draws from two points. The demo now gets an hourly daily curve of its own (night trough, morning/evening peak), clearly marked as an approximation, instead of the real sources.',
        'Correction: a short click/press now ALWAYS opens the detail page (node as well as center pill) - before, it was exactly the other way round for group nodes. A long press (ring turns completely yellow) changes the level instead: on a group node to green and one level deeper, on the pill to green and one level back. If it does not go in the respective direction (leaf without members, or already level 1), the ring turns briefly red instead - without effect. The new behaviour is now also shown prominently in the introduction tour.',
        'Fix: after switching back from a nested level with a long group name (e.g. "Kitchen & household"), "House" was stretched to the old, larger text width instead of appearing at its natural size - the fixed width setting of the previous name was not reset.',
        'Fix: a long group name (e.g. "Kitchen & household") could protrude beyond the edge of the center pill when nesting - the name width is now adapted to the actual pill geometry like for every outer node.',
        'Fix: the back badge when nesting sat in the middle of the pill - it now sits like the other badges (warning triangle, meter badge, minus badge) directly on the pill edge, top left, the only corner position still free there.',
        'New: the detail page of a switch group member (MeterHubVirtual contract 1.4) now shows a real switch button or, for a group without a whole of its own, the state (off/partially/on) - previously this existed only at the node itself, which is exactly covered while the detail page is open.',
        'Fix: the back badge when nesting is now a small circle with "‹" instead of a text chip - the same look as the existing "›" badge on group nodes without a known member count. The name of the parent level is shown as a hover tooltip.',
        'New: the "automatic demo run" now occasionally also shows the health/diagnostics panel (solar yield vs. expectation, MPPT string comparison, insulation resistance) - the "isolated demo mode" generates a plausible diagnosis derived from the current solar value for it, since there is no real InverterHub instance there.',
        'Fix: the back navigation when nesting collided at EVERY tile edge (top with the title bar, bottom likewise) with WebFront\'s own chrome, which lies there as a layer of its own over the content - it now sits directly in the center pill itself ("‹ parent level" above the name), where nothing is guaranteed to be covered.',
        'The automatic demo run now waits 8 instead of 20 seconds of inactivity before it starts - with group nodes present it preferably nests one of them, shows a detail page in it and nests back again.',
        'Fix: the breadcrumb line (nesting) sat too high and collided with the WebFront\'s own tile frame in embedded views - moved down by 20px.',
        'New: switch groups (MeterHubVirtual contract 1.4) - a small switch button at the node switches a single member (e.g. a Z-Wave lamp) or a whole group (off/partially/on) directly in the tile, transport-neutral via the same RequestAction binding as for wallboxes - respects demo mode.',
        'New: nesting - group nodes (virtual meters with sub-meters, MeterHubVirtual contract 1.3 or nested "More consumers") carry a meter badge; a short click opens the next level (the node becomes the center pill, its members arrange themselves around it - to any depth), a click on the pill or the breadcrumb line leads back. A long click (500 ms, fill ring) still opens the detail page. Subtracted members (negative factor) appear dashed with a minus.',
        'New: "Automatic demo run" (instance property, default off) - the tile opens detail pages and nests/unnests group nodes by itself during inactivity, pauses at every touch. For showcase instances.',
        'Fix: the lightning arcs on the house node looked jittery on a very wide pill (many devices), because their sampling along the edge makes jumps of different size at the curve and the straight side - amplitude/fineness now adapt to the aspect ratio and stay unchanged for a circular shape.',
        'New: a manually entered wallbox or other consumer ("More consumers") can now carry any number of additional value fields (JSON line, e.g. "vinID"/"rangeKmID") - they appear automatically in the "Current values" table of the detail page, exactly as with automatically detected devices.',
        'Fix: with very many devices, the widened house table looked like a thin bar - the height now grows proportionally at extreme widths, so it remains a roundish rectangle.',
        'Fix: with a wide tile a lot of space stayed unused on the left/right (the arrangement was never allowed to become wider than high) - the canvas now adapts to the actual tile width, so that with many devices (chip shape) considerably more of them fit without getting smaller.',
        'New: "Isolated demo mode" (instance property) switches off every automatic device detection - grid/PV/battery/house then come exclusively from the manual core fields. For a pure showcase instance with invented but arithmetically consistent values (a mix of real live measurements and invented extra consumers does not add up arithmetically otherwise).',
        'New: a manually entered wallbox ("More consumers") can now additionally carry a SocID (JSON line, not a form field of its own) - it then shows the state of charge at the node, as with automatically detected vehicles.',
        'New: the tile now shows a small field at the bottom with the current EMS switching decision including its reason (e.g. "Grid charging – Grid Rewards (Tibber)"), provided the EMS module supplies the contract EMS_GetCurrentDecision(). Purely informational, without any effect on the system.',
        'Fix: with certain node labels the complete tile rendering aborted in Safari ("Invalid value for <text> attribute textLength"), while Chrome/Firefox silently ignored the faulty value - a rounding error near the circle limit is now reliably caught.',
        'New "?" button at the top right shows the introduction tour again at any time - regardless of whether it has been confirmed before. Intended for shared instances (e.g. a demo/showcase instance with a shared login) where every visitor should be able to start the tour themselves.',
        'The power chart, the energy bars of the last 14 days and the ghost ring/self-sufficiency/PV forecast ring now discard individual implausible archive values (e.g. a defective measurement in the order of megawatts on a household system) instead of letting them flow into the display unchecked.',
        'Demo mode now also detects when OCPPHub itself is in demo mode (OHUB_IsDemoMode()) - our wallbox control then also hides for that device, instead of showing buttons that would only be rejected on click anyway.',
        'New "demo mode" (instance property): an instance marked this way still shows all devices, but hides every wallbox control completely and also rejects control commands on the server side - for demo/showcase instances without any effect on real devices.',
        'New federation contract NRGDASH_GetPriceAt()/NRGDASH_GetPriceSeries(): other modules can now query the electricity price valid at any point in time (real Tibber slots, otherwise reconstructed from our own BDEW price history) directly from us, instead of building the price determination a second time - a basis for cost evaluations over any period (day/month/year/lifetime), no longer just today.',
        'The current limit slider of the wallbox control now additionally shows the percentage of the maximum charging power, has a grid (tick marks) and marks half power as a point of its own - upper/lower limits still come exclusively from the respective contract (real device limits, no flat value).',
        'The power chart on the device detail page reports missing archive data and points to the form button for switching archiving on (the visualization does not switch on logging of foreign variables by itself).',
        'Wallbox control (start/stop/enable/limit) now gives visible feedback on whether the command was sent and whether the wallbox actually reacts afterwards - instead of staying completely silent on success as before. If the partner module supplies a concrete rejection reason (e.g. why a charge command currently has no effect), it now appears prominently right above the control buttons.',
        'Wallboxes via OCPPHub (OCPP 1.6J) are now detected automatically. The device detail page now offers manufacturer-independent wallbox control (charging enable, current limit for ChargerHub AND OCPPHub, plus start/stop/daily override for OCPP charge points), provided no other instance holds control authority.',
        'From many consumers on, the house node automatically switches from the circle to a "chip" shape, so that the individual nodes do not have to keep shrinking.',
        'Cost savings calculation now uses real electricity prices (Tibber Grid Rewards, otherwise automatically the BDEW household average) instead of a fixed value, including a breakdown by grid fee/tariff/grid reward revenue on the device detail page.',
        'The detail page now shows a table of all relevant electrical values per device, also per MPPT string and per battery tower.',
        'Battery node shows the state of charge additionally as a rising fill level, diagnostic warnings now appear directly at the affected node instead of only in the separate diagnostics badge.',
        'Dashed "ghost ring" compares the current power of each node with yesterday at the same time of day.',
        'Solar node shows a progress ring (today\'s yield vs. daily forecast), grid node an electricity price sparkline with cost ticker, house node a self-sufficiency arc.',
        'Connection lines get thicker with power and mark today\'s daily peak; with a StromGedacht instance installed, the grid traffic light subtly tints the tile background.',
        'Display details (show/hide inactive nodes, coupling of lightning/glow to power, effect intensity) are set by each user in the WebFront - pull the tile open with the double arrow.',
        'Event-driven update (immediate push on every value change) instead of a pure 5-minute cycle.',
        'Real house load (IHUBTILE_GetHouseLoad) preferred over the calculated approximation, if configured.',
        'Manual data points and a freely editable consumer list - the tile now also runs entirely without an installed partner module.',
        'Full display settings (background colour, font, transition time, flow speed) like InverterHubTile.',
        'Individual automatically found devices can now be shown/hidden without entering them manually again.',
        'A plugged-in, non-charging wallbox no longer animates a flow arrow without real power.',
        'Health/diagnostics display (yield vs. forecast, MPPT string comparison, insulation resistance) calculated by itself, no InverterHubMonitor instance needed any more.',
        'Vehicle detection at wallboxes: Tesla vehicles detected fully automatically via Tessie (name + state of charge), ChargerHub wallboxes now correctly included as well.',
        'The module is now called "NRG-Stack Dashboard Energiefluss" (previously "NRG Dashboard"/"Energiefluss tile") - existing instances remain fully functional.',
        'A click on a device node opens its details as a separate, tile-filling page (power history, energy balance, all contract fields including phase values) - fully automatic from the existing contracts, without additional setup.',
        ],
        '0.9.73' => [
            'New: quota button at the top left shows self-sufficiency and self-consumption rate as two Apple-Watch-like rings for today - a click opens a table with both values for day, month, year and total. Replaces the previous self-sufficiency arc at the house node, which could only do "today".',
            'The cost ticker at the grid node now shows the pure ct/kWh price (import price or feed-in tariff) instead of the hourly cost extrapolated to the current power.',
            'Quota panel and diagnostics panel now close by themselves after 30 seconds.',
        ],
        '0.9.159' => [
        '✨ New: the detail page of every wallbox shows a simple overview of the current or last charging session at the top - status, start and end of charging, charging time, energy charged, cost and current charging power. Also a "Full power" button (boost) that switches on the charging enable and sets the current limit to the maximum (suggestion from the forum).',
        ],
        '0.9.170' => [
        '💶 New: the detail page of the grid node shows "Feed-in revenue today" and "… this month" (fed-in kWh times feed-in tariff). To use it, enter the feed-in tariff in ct/kWh in the form; without a tariff no row appears. In addition: annual and 12-month revenue, a recommended monthly advance payment and - with the new form field "Monthly advance payment" - the reconciliation with the actual revenue including a projection of the annual settlement.',
        ],
        '0.9.169' => [
        'The level-change animation "circular waves" now looks like a stone in a lake: several rings in the colour and strength of the node edge travel outwards one after another from the node edge and fade as they go - nothing is visible inside the node itself.',
        '✨ New: "Animation on level change" now includes "head nod" - the same calm sequence as the head shake, only the node nods around the horizontal axis. An already chosen option "random" is kept and now also rolls the head nod. Also new: "drain" - the node turns towards the center while shrinking, as if sucked into a water drain.',
        ],
    ];
    private const ATTR_REVIEW_HINT_GONE = 'ReviewHintDismissed';
    private const FORUM_URL = 'https://community.symcon.de/t/modul-nrg-stack-dashboard-energiefluss-kachel-3d-karte-verlaufs-charts-fuer-den-ganzen-verbund/144394';
    private const LICENSE_URL = 'https://github.com/DG65/NRGDashboard/blob/ems-integration/LICENSE';
    private const PAYPAL_URL = 'https://paypal.me/DietmarGureth';

    /** Cache fuer legacyValue() - IPS_GetConfiguration() ist teuer genug,
     *  um sie nicht je Doppelpfeil-Variable erneut aufzurufen. */
    private ?array $legacyConfigCache = null;

    public function Create()
    {
        parent::Create();
        // Gemeinsame Texte aus libs/FormLayout.php und libs/FormStatus.php (NRGDASH_Text): Uebersetzer eintragen, bis das Modul selbst umgestellt ist
        NRGDASH_Text::setzen(fn (string $text): string => $this->Translate($text));

        $this->RegisterAttributeString('DeviceCache', '[]');
        $this->RegisterAttributeString('DiagnosticsCache', '[]');
        $this->RegisterAttributeInteger('LastDiscoveryTs', 0);
        $this->RegisterAttributeString('SeenNews', '');
        // "Wozu dieses Modul?" (SUITE.md "Einheitliche Formular-Optik" Punkt 0,
        // 14.09.2026, EMS/Dietmar: Praxistest-Auslöser war Sepps Rückmeldung
        // "er wusste am Anfang nicht was er damit machen kann") - einmalig
        // dismissible, NICHT versioniert wie das News-Panel, da sich der Zweck
        // eines Moduls nicht mit jedem Release ändert.
        $this->RegisterAttributeBoolean('PurposeIntroGone', false);
        // Gestern-Vergleich als Geisterring (28.08.2026, Dietmar: "alles
        // direkt umsetzen") - je powerID der zuletzt ermittelte Wert von
        // "gestern zur gleichen Uhrzeit" + Abrufzeitpunkt, damit
        // buildPayload() (ereignisgesteuert, sehr haeufig via MessageSink())
        // nicht bei jedem Aufruf eine Archivabfrage ausloest.
        $this->RegisterAttributeString('YesterdayCache', '{}');
        // PV-Prognose-Fortschrittsring (28.08.2026) - Tagesertrag bislang
        // vs. Prognose-Tagesgesamtwert, throttled aus demselben Grund wie
        // YesterdayCache (Tagesintegration ueber DaySeries() waere sonst bei
        // jedem ereignisgesteuerten buildPayload()-Aufruf zu teuer).
        $this->RegisterAttributeString('PvForecastCache', '{}');
        // Peak-Marker auf der Speiche (28.08.2026) - dieselbe Throttle-
        // Begruendung wie YesterdayCache.
        $this->RegisterAttributeString('PeakTodayCache', '{}');
        // Quoten-Knopf (23.09.2026): Tageswert steckt bereits im Haupt-Payload
        // (fuer die Ringe im Knopf selbst), Monat/Jahr/Gesamt laedt der Knopf
        // erst bei Klick nach - Cache verhindert, dass buildPayload() bei jedem
        // Aufruf erneut PowerToEnergy() ueber den heutigen Tag rechnet.
        $this->RegisterAttributeString('DayQuotasCache', '{}');
        $this->RegisterAttributeBoolean(self::ATTR_REVIEW_HINT_GONE, false);
        // Einfuehrungs-Tour bei erster Benutzung (28.08.2026, Dietmar:
        // "eine Tour die bei der ersten Benutzung eingeblendet und nur per
        // Haken ausgeblendet werden kann") - je Instanz einmalig, WebFront-
        // seitig (nicht nur Konsole, da die Kachel-Feinheiten gerade dort
        // erlebt werden). Bestaetigung kommt ueber den WebHook zurueck
        // (ProcessHookData(), ?dismissTour=1) - die Kachel selbst hat als
        // sandboxed HTML-SDK-Tile keinen anderen Rueckkanal in die Instanz.
        $this->RegisterAttributeBoolean('TourSeen', false);
        $this->RegisterPropertyInteger('ColorBackground', self::DEF_BACKGROUND);
        // Wählbarer Formular-Aufbau (SUITE.md 3a): Liste {Key, Panel, Opened, Closed, Hidden, Pos}, leer = Standard
        $this->RegisterPropertyString('FormLayout', '[]');
        $this->RegisterPropertyString('FontFamily', self::DEF_FONT);

        // Anzeige-Feinheiten "hinter dem Doppelpfeil" (28.08.2026, Dietmar:
        // "ich möchte, dass Du solche Einstellungen hinter den Doppelpfeil
        // oben rechts auf der Kachel stellst" - NICHT ein selbstgebautes
        // Panel in der Kachel, sondern echte Instanz-Variablen mit
        // EnableAction(). Muster: Prognose/Energiebilanz (Dietmar dort,
        // 26.08.2026: "Bau alles um" - alle bisher konsolenpflichtigen
        // Einstellungen hinter den Doppelpfeil legen). Eine aufgezogene
        // Kachel zeigt beim Klick auf den WebFront-Doppelpfeil NIE das
        // eigene Kachel-HTML, sondern die Standardansicht der Instanz-
        // Kinder (SUITE.md Punkt 10) - eigene Variablen mit EnableAction()
        // erscheinen dort automatisch als Schalter/Zahlenfeld, bedienbar
        // OHNE Konsolenzugriff (WebFront-Nutzer haben keinen).
        //
        // Erweitert 10.09.2026 (Dietmar: "alle Steuermöglichkeiten die wir
        // derzeit für die Animation haben" hierher, einschl. eines Schalters
        // fuer die "Rolling Funktion" = automatische Vorfuehrung) um
        // TransitionMs/FlowRefW (vorher NumberSpinner in der Konsole) und
        // DemoAutoTour (vorher CheckBox in der Konsole) - damit laesst sich
        // z.B. eine gerade laufende automatische Vorfuehrung auch OHNE
        // Konsolenzugriff direkt im WebFront stoppen.
        //
        // HideInactive/TransitionMs/FlowRefW/DemoAutoTour waren bis hierher
        // Properties - Migration beim erstmaligen Anlegen der jeweiligen
        // Variable uebernimmt den zuvor gespeicherten Property-Wert aus der
        // rohen Konfiguration (legacyValue()), damit eine bereits
        // angepasste Einstellung beim Umbau nicht stillschweigend
        // zurueckfaellt.
        $doppelpfeil = [
            'HideInactive'    => [NRGDASH_Text::t('Hide inactive nodes instead of just greying them out'), 200, false],
            'CoupleBoltPower' => [NRGDASH_Text::t('Couple lightning arcs to power'), 201, true],
            'CoupleGlowPower' => [NRGDASH_Text::t('Couple glow to power'), 202, true],
            'DemoAutoTour'    => [NRGDASH_Text::t('Automatic demo run (opens detail pages/levels by itself during inactivity)'), 205, false],
        ];
        foreach ($doppelpfeil as $ident => [$caption, $pos, $default]) {
            $isNew = @IPS_GetObjectIDByIdent($ident, $this->InstanceID) === false;
            $this->RegisterVariableBoolean($ident, $caption, '', $pos);
            $this->EnableAction($ident);
            if ($isNew) {
                $this->SetValue($ident, (bool) $this->legacyValue($ident, $default));
            }
        }
        $isNewIntensity = @IPS_GetObjectIDByIdent('EffectIntensity', $this->InstanceID) === false;
        $this->RegisterVariableInteger('EffectIntensity', NRGDASH_Text::t('Effect intensity (lightning/glow)'), '~Intensity.100', 203);
        $this->EnableAction('EffectIntensity');
        if ($isNewIntensity) {
            $this->SetValue('EffectIntensity', (int) $this->legacyValue('EffectIntensity', 100));
        }
        $isNewFlowRef = @IPS_GetObjectIDByIdent('FlowRefW', $this->InstanceID) === false;
        $this->RegisterVariableInteger('FlowRefW', NRGDASH_Text::t('Flow speed: power for top speed'), '', 204);
        $this->EnableAction('FlowRefW');
        if ($isNewFlowRef) {
            $this->SetValue('FlowRefW', (int) $this->legacyValue('FlowRefW', self::DEF_FLOWREF));
        }
        $isNewTransition = @IPS_GetObjectIDByIdent('TransitionMs', $this->InstanceID) === false;
        $this->RegisterVariableInteger('TransitionMs', NRGDASH_Text::t('Transition time active/inactive (0 = no animation)'), '', 206);
        $this->EnableAction('TransitionMs');
        if ($isNewTransition) {
            $this->SetValue('TransitionMs', (int) $this->legacyValue('TransitionMs', self::DEF_TRANSITION));
        }
        // Ebenenwechsel-Animationen (10.09.2026, Dietmar: erst ein
        // Verbotszeichen fuer den blockierten Fall vorgeschlagen, dann
        // verworfen ("das gefällt mir überhaupt nicht") - stattdessen je 3
        // Varianten fuer Erfolg (Ebene wechselt tatsaechlich) UND Blockiert
        // (geht nicht weiter), plus "Zufällig". Auswahl-Profile (Ganzzahl
        // mit Assoziationen) statt Bool/freier Zahl, damit WebFront eine
        // Auswahlliste statt eines Zahlenfelds zeigt.
        // Reihenfolge (06.10.2026, Dietmar): 0 Kopfnicken, 1 Abfluss,
        // 2 Funkenschauer, 3 Portal-Iris, 4 Zufällig. Kreiswellen wanderten in
        // die Blockiert-Liste. Frühere Belegungen werden umgestellt (Kreiswellen
        // -> Funkenschauer):
        //  - Abfluss-Fassung (0 Nicken,1 Funken,2 Iris,3 Wellen,4 Abfluss,5 Zufällig)
        //  - Nicken-Fassung (0 Nicken,1 Funken,2 Iris,3 Wellen,4 Zufällig)
        //  - Zwischenfassung (0 Funken,1 Iris,2 Wellen,3 Nicken,4 Zufällig)
        //  - bis 0.9.168 (0 Funken,1 Iris,2 Wellen,3 Zufällig)
        $openAnimMap = null;
        if (IPS_VariableProfileExists('NRGDASH.OpenAnimStyle')) {
            $assoc = IPS_GetVariableProfile('NRGDASH.OpenAnimStyle')['Associations'] ?? [];
            $byVal = array_column($assoc, 'Name', 'Value');
            if (in_array($byVal[1] ?? '', ['Abfluss', NRGDASH_Text::t('Drain')], true)) { // 'Abfluss' = Altbestand (deutsche Namen früherer Fassungen)
                $openAnimMap = null; // schon neue Belegung
            } elseif (isset($byVal[5])) {
                $openAnimMap = [0 => 0, 1 => 2, 2 => 3, 3 => 2, 4 => 1, 5 => 4];
            } elseif (($byVal[0] ?? '') === 'Kopfnicken') {
                $openAnimMap = [0 => 0, 1 => 2, 2 => 3, 3 => 2, 4 => 4];
            } elseif (isset($byVal[4])) {
                $openAnimMap = [0 => 2, 1 => 3, 2 => 2, 3 => 0, 4 => 4];
            } else {
                $openAnimMap = [0 => 2, 1 => 3, 2 => 2, 3 => 4];
            }
        }
        $this->ensureEnumProfile('NRGDASH.OpenAnimStyle', [
            0 => NRGDASH_Text::t('Head nod'), 1 => NRGDASH_Text::t('Drain'), 2 => NRGDASH_Text::t('Spark shower'), 3 => NRGDASH_Text::t('Portal iris'), 4 => NRGDASH_Text::t('Random'),
        ]);
        // alter Eintrag 5 (Zufällig der Abfluss-Fassung) - nur löschen, wenn er noch existiert
        // (IPS meldet sonst eine Warnung, die Create() abbricht)
        if (in_array(5, array_column(IPS_GetVariableProfile('NRGDASH.OpenAnimStyle')['Associations'] ?? [], 'Value'), true)) {
            IPS_SetVariableProfileAssociation('NRGDASH.OpenAnimStyle', 5, '', '', -1);
        }
        $openAnimVarID = @IPS_GetObjectIDByIdent('OpenAnimStyle', $this->InstanceID);
        if ($openAnimMap !== null && $openAnimVarID !== false) {
            $old = (int) GetValue($openAnimVarID);
            if (isset($openAnimMap[$old])) {
                SetValue($openAnimVarID, $openAnimMap[$old]);
            }
        }
        $isNewOpenAnim = @IPS_GetObjectIDByIdent('OpenAnimStyle', $this->InstanceID) === false;
        $this->RegisterVariableInteger('OpenAnimStyle', NRGDASH_Text::t('Animation on level change'), 'NRGDASH.OpenAnimStyle', 207);
        $this->EnableAction('OpenAnimStyle');
        if ($isNewOpenAnim) {
            $this->SetValue('OpenAnimStyle', 2);
        }
        // Reihenfolge (06.10.2026): 0 Kopfschütteln, 1 Kreiswellen, 2 Schwindel-
        // Sternchen, 3 Häufchen, 4 Zufällig (vorher 0,1 Schwindel,2 Häufchen,3 Zufällig).
        $blockedMap = null;
        if (IPS_VariableProfileExists('NRGDASH.BlockedAnimStyle')) {
            $bAssoc = array_column(IPS_GetVariableProfile('NRGDASH.BlockedAnimStyle')['Associations'] ?? [], 'Name', 'Value');
            if (($bAssoc[1] ?? '') === 'Schwindel-Sternchen') {
                $blockedMap = [0 => 0, 1 => 2, 2 => 3, 3 => 4];
            }
        }
        $this->ensureEnumProfile('NRGDASH.BlockedAnimStyle', [
            0 => NRGDASH_Text::t('Head shake'), 1 => NRGDASH_Text::t('Circular waves'), 2 => NRGDASH_Text::t('Dizzy stars'), 3 => NRGDASH_Text::t('Little pile'), 4 => NRGDASH_Text::t('Random'),
        ]);
        $blockedVarID = @IPS_GetObjectIDByIdent('BlockedAnimStyle', $this->InstanceID);
        if ($blockedMap !== null && $blockedVarID !== false) {
            $oldB = (int) GetValue($blockedVarID);
            if (isset($blockedMap[$oldB])) {
                SetValue($blockedVarID, $blockedMap[$oldB]);
            }
        }
        $isNewBlockedAnim = @IPS_GetObjectIDByIdent('BlockedAnimStyle', $this->InstanceID) === false;
        $this->RegisterVariableInteger('BlockedAnimStyle', NRGDASH_Text::t('Animation when no further level is possible'), 'NRGDASH.BlockedAnimStyle', 208);
        $this->EnableAction('BlockedAnimStyle');
        if ($isNewBlockedAnim) {
            $this->SetValue('BlockedAnimStyle', 0);
        }
        // Saison-Effekte (16.10.2026, Dietmar: "Gimmicks zu Halloween, evtl. auch mit Gruselgeräuschen"):
        // Automatisch vom 24.10. bis 01.11., sonst aus - oder fest ein/aus. Geräusche separat und
        // standardmäßig AUS (Browser spielen Ton erst nach einem Klick, und nicht jeder will Ton).
        $this->ensureEnumProfile('NRGDASH.Seasonal', [
            0 => NRGDASH_Text::t('Automatic (by season)'), 1 => NRGDASH_Text::t('Off'), 2 => NRGDASH_Text::t('Always on: spooky season (to try out)'), 3 => NRGDASH_Text::t('Always on: winter season (to try out)'), 4 => NRGDASH_Text::t('Always on: festive season (to try out)'), 5 => NRGDASH_Text::t('Always on: spring season (to try out)'),
        ]);
        $this->ensureEnumProfile('NRGDASH.SeasonalSound', [0 => NRGDASH_Text::t('Off'), 1 => NRGDASH_Text::t('Sounds on')]);
        $this->ensureEnumProfile('NRGDASH.SeasonalBg', [0 => NRGDASH_Text::t('Dark with the effects'), 1 => NRGDASH_Text::t('Always default'), 2 => NRGDASH_Text::t('Always dark (night sky)')]);
        $isNewSeasonal = @IPS_GetObjectIDByIdent('Seasonal', $this->InstanceID) === false;
        $this->RegisterVariableInteger('Seasonal', NRGDASH_Text::t('Seasonal effects'), 'NRGDASH.Seasonal', 209);
        $this->EnableAction('Seasonal');
        $isNewSeasonalSound = @IPS_GetObjectIDByIdent('SeasonalSound', $this->InstanceID) === false;
        $this->RegisterVariableInteger('SeasonalSound', NRGDASH_Text::t('Seasonal effects: sounds'), 'NRGDASH.SeasonalSound', 210);
        $this->EnableAction('SeasonalSound');
        // Bestehende Instanzen: alte Namen auf die neutralen umstellen (nur wenn nicht vom Nutzer umbenannt)
        foreach ([['Seasonal', 'Saison-Effekte (Halloween)', NRGDASH_Text::t('Seasonal effects')], ['SeasonalSound', 'Saison-Effekte: Gruselger' . html_entity_decode('&auml;', ENT_QUOTES, 'UTF-8') . 'usche', NRGDASH_Text::t('Seasonal effects: sounds')]] as [$sIdent, $sOld, $sNew]) {
            $sVid = @IPS_GetObjectIDByIdent($sIdent, $this->InstanceID);
            if ($sVid && IPS_GetName($sVid) === $sOld) { IPS_SetName($sVid, $sNew); }
        }
        $isNewSeasonalBg = @IPS_GetObjectIDByIdent('SeasonalBg', $this->InstanceID) === false;
        $this->RegisterVariableInteger('SeasonalBg', NRGDASH_Text::t('Seasonal effects: background'), 'NRGDASH.SeasonalBg', 211);
        $this->EnableAction('SeasonalBg');
        if ($isNewSeasonalBg) { $this->SetValue('SeasonalBg', 0); }
        if ($isNewSeasonal) { $this->SetValue('Seasonal', 0); }
        if ($isNewSeasonalSound) { $this->SetValue('SeasonalSound', 0); }
        // Manuelle Konfiguration (Dietmar, 27.07.2026: volle Parität zu
        // InverterHubTile - die Kachel muss auch OHNE jedes installierte
        // Partnermodul laufen können, rein über manuell zugewiesene
        // Variablen). Wird zusätzlich zur automatischen Discovery ausgewertet,
        // nicht als Ersatz dafür - wer nichts eintraegt, merkt nichts davon.
        $this->RegisterPropertyInteger('ManualPvID', 0);
        $this->RegisterPropertyInteger('ManualGridID', 0);
        $this->RegisterPropertyBoolean('ManualGridInvert', false);
        $this->RegisterPropertyInteger('ManualBatID', 0);
        $this->RegisterPropertyBoolean('ManualBatInvert', false);
        $this->RegisterPropertyInteger('ManualSocID', 0);
        $this->RegisterPropertyInteger('ManualHouseID', 0);
        // Weitere Verbraucher (Dietmar, 27.07.2026: "nicht jeder Haushalt hat
        // dieselben Geräte" - frei editierbare Liste, unabhängig von jedem
        // Hub-Modul, analog InverterHubTiles Consumers-Property).
        $this->RegisterPropertyString('Consumers', '[]');
        // Fahrzeug-Zuordnung fuer Wallboxen (1:1 aus InverterHubTile
        // uebernommen, Verbund-Absprache 29.07.2026: Dietmar wollte bei
        // eingestecktem Auto Name+Ladestand des ERKANNTEN Fahrzeugs sehen,
        // nicht nur "Wallbox aktiv" - die Zuordnung wandert komplett zu uns,
        // InverterHubTile streicht ihre eigene Fassung).
        $this->RegisterPropertyString('Vehicles', '[]');
        $this->RegisterPropertyInteger('MatchToleranceSec', self::DEF_MATCH_TOLERANCE);
        // Eigene Gesundheits-/Diagnose-Berechnung (Dietmar, 29.07.2026: die
        // Anzeige war nach dem Loeschen der InverterHubMonitor-Instanz leer,
        // gleicher Grund wie beim Sankey - Datenquelle war eine Zwischen-
        // Instanz, die er nicht mehr haben wollte). Ertrag-vs-Prognose
        // braucht Einstrahlung + PV-Prognose-Instanz, Riso nur die Schwelle
        // (kein Herstellerdefault ohne Bestaetigung - Tester-Wunsch,
        // uebernommen von InverterHubMonitor).
        $this->RegisterPropertyInteger('IrradianceID', 0);
        $this->RegisterPropertyInteger('PvfInstance', 0);
        $this->RegisterPropertyInteger('RisoWarnKOhm', 0);
        // Strompreis-Quelle fuer die "Kosten heute"-Kennzahl auf den
        // Detailseiten (Dietmar, 28.08.2026: "schau mal welche Module wir
        // haben" - TibberGridReward liefert TIBBERGR_GetPriceCurve()).
        // Leer = automatisch bei genau einer installierten Instanz, analog
        // PvfInstance/IrradianceID.
        $this->RegisterPropertyInteger('TibberInstance', 0);
        // Einspeiseverguetung in ct/kWh fuer die Erloes-Anzeige am Netzknoten
        // (Dietmar, 12.09.2026: "Bezug als Kosten zum Tibber-Preis und
        // Einspeisung als Erloes zur Einspeiseverguetung"). Zahl statt
        // Variablen-ID (Kernprinzip 1: keine manuell verknuepften IDs; EMS
        // bietet den Wert in keinem Vertrag an). 0 = keine Erloes-Anzeige -
        // bewusst kein Tarif als Vorgabe (keine eigene Anlage als Norm).
        $this->RegisterPropertyFloat('FeedInTariffCt', 0.0);
        $this->RegisterPropertyFloat('FeedInAbschlagEUR', 0.0);
        // Fester Bezugspreis (brutto, ct/kWh) fuer die Ladesitzungs-Kosten
        // (13.09.2026) - 0 = automatisch (Tibber inkl. Archiv, sonst BDEW-
        // Naeherung). Ersatz, bis EMS einen Bezugstarif-Vertrag liefert.
        $this->RegisterPropertyFloat('PurchasePriceCt', 0.0);
        // Eigene Bezugspreise mit Gueltig-ab-Datum (21.10.2026, Forum Horst: Festpreis 12 ct unter dem BDEW-Preis): Liste
        // [{ValidFrom: 'JJJJ-MM-TT', PriceCt}], gilt vor EMS, Tibber und BDEW. Leer = bisheriges Verhalten.
        $this->RegisterPropertyString('PurchasePriceList', '[]');
        // Ersatz-Strompreis fuer Kosten-Kennzahlen OHNE Tibber-Instanz
        // (Dietmar, 28.08.2026: "Quartalsweise den Haushalts-Durchschnitts-
        // preis bei BDEW anfragen und in eine DB eintragen ... das sollte
        // auch das ausgelieferte Modul ganz ohne Dich koennen"). Die BDEW-
        // Strompreisanalyse (bdew.de, vierteljaehrlich Jan/Apr/Jul/Okt) hat
        // KEINE API/PDF-Parsing noetig - die Uebersichtsseite selbst nennt
        // die aktuelle Kennzahl bereits als Klartext-Satz ("... betraegt
        // ... durchschnittlich XX,X ct/kWh"), siehe FetchBdewPrice(). Die
        // "DB" ist ein einfaches Attribut (JSON-Array aus {fetchedAt,
        // priceCtPerKWh}), damit auch nach Jahren noch der zuletzt bekannte
        // Wert vorliegt, selbst wenn ein spaeterer Abruf fehlschlaegt (Seite
        // umgebaut, kein Internet etc.).
        $this->RegisterAttributeString('BdewPriceHistory', '[]');
        $this->RegisterAttributeInteger('BdewLastTry', 0);
        // Knoten-Anordnung per Drag & Drop (23.09.2026, Dietmar: "kommt öfter
        // vor, dass die automatische Anordnung nicht passt") - Array der
        // item.key-Werte in Wunsch-Reihenfolge, NICHT frei wählbare
        // Pixel-Positionen: die radiale/Pillen-Geometrie (computeLayout() in
        // module.html) bleibt unverändert, nur WELCHES Gerät in welchem Slot
        // der Reihenfolge steht, wird hier gespeichert. Neue Geräte (Key
        // nicht in der Liste) hängen sich automatisch ans Ende, entfernte
        // Geräte fallen beim Anwenden einfach raus (siehe applyCustomOrder()
        // in module.html) - kein Abgleich/keine Migration hier nötig.
        $this->RegisterAttributeString('NodeOrder', '[]');
        // Wallboxen, die beim Aufschachteln als Mitglied einer Gruppe ausgeblendet wurden (22.10.2026): Ihre Stecker-/Fahrzeugdaten
        // brauchen wir weiter fuer die Fahrzeug-Zuordnung der Mitglieder auf Ebene 2 (siehe AbsorbedVehicleMap()).
        $this->RegisterAttributeString('AbsorbedWallboxes', '[]');
        $this->RegisterTimer('NRGDASH_BdewCheck', 0, 'NRGDASH_CheckBdewPrice($_IPS[\'TARGET\']);');
        // Ein-/Ausblenden bereits automatisch gefundener Geraete (Dietmar,
        // 27.07.2026: "man könnte auch durchaus eine Liste anbieten und
        // dann einschalten... oder umgekehrt ausschalten" - passt besser zu
        // unserem Discovery-Modell als erneutes manuelles Eintragen). Nur
        // die Spalten Key+Enabled werden ausgewertet (siehe
        // deviceVisibilityMap()); Geraet/Quelle sind reine Anzeige, werden
        // bei jedem Formular-Oeffnen frisch aus dem Discovery-Cache befuellt
        // (Store-Review-Regel: berechnete Anzeigespalten nicht zurueckschreiben,
        // "loadValuesFromConfiguration": false in form.json).
        $this->RegisterPropertyString('DeviceVisibility', '[]');
        $this->RegisterAttributeString('GroupCandidates', '[]');
        // Vorfuehr-/Demomodus (01.09.2026, Dietmar: "EMS Modulvorstellung" -
        // eine zusaetzliche Instanz zur Praesentation des ganzen Verbunds,
        // "sie duerfen keine Auswirkungen auf das System haben"). Schaltet
        // die Wallbox-Steuerung (Start/Stopp/Freigabe/Limit,
        // ChargerControlInfo()) instanzweise hart ab, statt sie nur zu
        // verstecken - kuenftige Steuerbefehle muessen hier NICHT einzeln
        // ergaenzt werden, sie laufen alle ueber denselben ChargerControlInfo()-
        // Rueckgabewert.
        $this->RegisterPropertyBoolean('DemoMode', false);
        // Isolierter Demo-Modus (03.09.2026) - eigene Property, bewusst
        // getrennt von DemoMode (das blendet nur Steuer-Buttons aus, lässt
        // aber echte Live-Werte durch). Bei aktivem Schalter überspringt
        // Discover() JEDE automatische Geräte-Erkennung; Netz/PV/Batterie/
        // Haus kommen dann ausschließlich aus den manuellen Kern-Feldern.
        $this->RegisterPropertyBoolean('DemoIsolated', false);
        // Automatische Vorfuehrung (03.09.2026, Dietmar: "Es sollten auch
        // Detailseiten in der Demo eingeblendet werden, damit ein Interessent
        // vollumfaenglich sieht was ihn erwarten kann"): die Kachel oeffnet
        // bei Inaktivitaet von selbst Detailseiten und schachtelt Sammel-
        // knoten auf/zu. Rein clientseitig (module.html), pausiert bei jeder
        // Nutzerinteraktion. Nur fuer Vorstellungs-Instanzen gedacht. Seit
        // 10.09.2026 echte Variable statt Property (siehe $doppelpfeil
        // weiter unten) - so laesst sich eine laufende Vorfuehrung auch
        // direkt im WebFront stoppen, nicht nur ueber die Konsole.
        $this->RegisterTimer('NRGDASH_Refresh', 0, 'NRGDASH_Discover($_IPS[\'TARGET\']);');
        // Drosselung der Aktualisierungen an die Kachel (0.12.0, Symcon-Connect-Limit): Mindestabstand in Sekunden, 0 = aus (wie bis 0.11.9).
        $this->RegisterPropertyInteger('PushMinSec', 5);
        $this->RegisterTimer('NRGDASH_Push', 0, 'NRGDASH_FlushPush($_IPS[\'TARGET\']);');
        // Deklariert die Instanz als HTML-SDK-Kachel (GetVisualizationTile()
        // liefert den Inhalt). Ohne diesen Aufruf bindet WebFront die
        // Visualisierung nicht - die Kachel bleibt leer, unabhaengig von
        // Browser/Cache (Muster: InverterHubTile::Create()/ApplyChanges()).
        $this->SetVisualizationType(1);
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        // Gemeinsame Texte aus libs/FormLayout.php und libs/FormStatus.php (NRGDASH_Text): Uebersetzer eintragen, bis das Modul selbst umgestellt ist
        NRGDASH_Text::setzen(fn (string $text): string => $this->Translate($text));
        $this->SetTimerInterval('NRGDASH_Refresh', 5 * 60 * 1000);
        // Taeglich pruefen, ob ein neuer BDEW-Quartalswert faellig ist (die
        // Pruefung selbst ist billig, der eigentliche HTTP-Abruf laeuft nur
        // gedrosselt - siehe CheckBdewPrice()).
        $this->SetTimerInterval('NRGDASH_BdewCheck', 24 * 60 * 60 * 1000);
        $this->SetVisualizationType(1);
        // Standalone-Webseite fuer IPSView/Browser (WebView/Popup) - Muster
        // Prognoses Energiebilanz-Modul (Dietmar, 27.08.2026: "alle Kacheln
        // ... auch so vorbereiten, dass man sie in IPSView einbinden kann").
        if (IPS_GetKernelRunlevel() === KR_READY) {
            $this->RegisterHook('/hook/nrgdashtile' . $this->InstanceID);
        } else {
            $this->RegisterMessage(0, IPS_KERNELMESSAGE);
        }
        // Baseline-Status auch VOR dem ersten Discover()-Lauf sichtbar setzen -
        // sonst zeigt die Instanz bis zum ersten Timer-Tick keinen definierten
        // Zustand (Verbund-Konvention: Zustand sichtbar melden, nicht nur im Log).
        $this->SetStatus(102);
        // Sofortiger Discover()-Lauf statt auf den ersten 5-Minuten-Timer zu
        // warten (Fehlerbild 27.07.2026: nach einem Symcon-Neustart zeigte die
        // Kachel bis zu 5 Minuten lang veraltete Werte, weil RegisterMessage-
        // Abos den Neustart nicht ueberleben und ApplyChanges() bisher nur den
        // Timer stellte, ohne selbst neu zu abonnieren/zu rendern - IPS ruft
        // ApplyChanges() bei JEDEM Kernel-Start fuer jede Instanz auf, das ist
        // also der richtige Ort dafuer, nicht nur der Timer).
        $this->Discover();
        $this->CheckBdewPrice();
    }

    /**
     * "Stil zurücksetzen" (Muster: InverterHubTile::ResetStyle()). Setzt NUR
     * die Feldwerte der geöffneten Maske zurück, kein IPS_SetProperty +
     * IPS_ApplyChanges - Store-Review-Regel: ein Formular-Button darf nie
     * selbst persistieren, sonst hätte ein Fehlklick sofortige Wirkung statt
     * erst mit "Übernehmen" bestätigt zu werden.
     */
    public function ResetStyle(): void
    {
        $this->UpdateFormField('ColorBackground', 'value', self::DEF_BACKGROUND);
        $this->UpdateFormField('FontFamily', 'value', self::DEF_FONT);
        // Seit 28.08.2026 (TransitionMs/FlowRefW seit 10.09.2026 ebenso)
        // echte Variablen statt Formularfeld (Doppelpfeil), deshalb
        // SetValue() statt UpdateFormField() - ueber den Konsolen-Button
        // weiterhin erreichbar.
        $this->SetValue('HideInactive', false);
        $this->SetValue('CoupleBoltPower', true);
        $this->SetValue('CoupleGlowPower', true);
        $this->SetValue('EffectIntensity', 100);
        $this->SetValue('FlowRefW', self::DEF_FLOWREF);
        $this->SetValue('TransitionMs', self::DEF_TRANSITION);
        $this->SetValue('DemoAutoTour', false);
        $this->SetValue('OpenAnimStyle', 2);
        $this->SetValue('BlockedAnimStyle', 0);
        $this->SetValue('Seasonal', 0);
        $this->SetValue('SeasonalSound', 0);
        $this->SetValue('SeasonalBg', 0);
        $this->Render();
    }

    private function legacyValue(string $name, $default)
    {
        if ($this->legacyConfigCache === null) {
            $cfg = json_decode(IPS_GetConfiguration($this->InstanceID), true);
            $this->legacyConfigCache = is_array($cfg) ? $cfg : [];
        }
        return array_key_exists($name, $this->legacyConfigCache) ? $this->legacyConfigCache[$name] : $default;
    }

    /**
     * Legt bei Bedarf ein Ganzzahl-Variablenprofil mit Assoziationen an
     * (WebFront zeigt dafuer eine Auswahlliste statt eines Zahlenfelds) -
     * genutzt fuer OpenAnimStyle/BlockedAnimStyle (10.09.2026). Idempotent:
     * ein bereits vorhandenes Profil wird nur bei den Assoziationen
     * aufgefrischt, nie neu angelegt (IPS_SetVariableProfileAssociation
     * ersetzt einen vorhandenen Wert ohnehin, kein doppelter Eintrag).
     */
    private function ensureEnumProfile(string $profile, array $captions): void
    {
        if (!IPS_VariableProfileExists($profile)) {
            IPS_CreateVariableProfile($profile, VARIABLETYPE_INTEGER);
        }
        foreach ($captions as $value => $caption) {
            IPS_SetVariableProfileAssociation($profile, $value, $caption, '', -1);
        }
    }

    private function Render(): void
    {
        // Nach einer Bedienung sofort und ungedrosselt
        $this->pushTile(true);
    }

    /** Paket an die Kachel: gedrosselt und nur bei Aenderung, siehe libs/Push.php. $force = sofort (Bedienung). */
    private function pushTile(bool $force = false): void
    {
        $this->pushThrottled(fn () => $this->buildPayload(), 'NRGDASH_Push', $this->readIntProperty('PushMinSec', 5), $force, ['renderedAt']);
    }

    /** Nachlaufendes Paket nach einer Drosselung (Timer NRGDASH_Push), damit der letzte Stand sicher ankommt. */
    public function FlushPush(): void
    {
        if (IPS_GetKernelRunlevel() !== KR_READY || !IPS_InstanceExists($this->InstanceID)) {
            return;
        }
        try {
            $this->pushTile(false);
        } catch (\Throwable $e) {
            // der naechste Ereignis- oder Discover()-Lauf holt den Stand nach
        }
    }

    /**
     * WebFront-Bedienung der Doppelpfeil-Variablen (siehe Create()) - Wert
     * setzen, Kachel neu rendern. Muster: Prognose/Energiebilanz.
     */
    public function RequestAction($Ident, $Value)
    {
        $boolIdents = ['HideInactive', 'CoupleBoltPower', 'CoupleGlowPower', 'DemoAutoTour'];
        if (in_array($Ident, $boolIdents, true)) {
            $this->SetValue($Ident, (bool) $Value);
            $this->Render();
            return;
        }
        if ($Ident === 'EffectIntensity') {
            $this->SetValue($Ident, max(50, min(150, (int) $Value)));
            $this->Render();
            return;
        }
        if ($Ident === 'FlowRefW') {
            $this->SetValue($Ident, max(500, min(self::MAX_FLOWREF, (int) $Value)));
            $this->Render();
            return;
        }
        if ($Ident === 'TransitionMs') {
            $this->SetValue($Ident, max(0, min(5000, (int) $Value)));
            $this->Render();
            return;
        }
        if ($Ident === 'Seasonal' || $Ident === 'SeasonalSound' || $Ident === 'SeasonalBg') {
            $this->SetValue($Ident, max(0, min($Ident === 'SeasonalSound' ? 1 : ($Ident === 'Seasonal' ? 5 : 2), (int) $Value)));
            $this->Render();
            return;
        }
        if ($Ident === 'OpenAnimStyle' || $Ident === 'BlockedAnimStyle') {
            $this->SetValue($Ident, max(0, min(4, (int) $Value)));
            $this->Render();
            return;
        }
        // Quoten-Knopf (23.09.2026, Dietmar: "Autarkie- und Selbstverbrauchsquoten
        // fuer Tag, Monat, Jahr und Gesamt") - kein Rendern noetig, nur die
        // Kennzahlen fuer den angefragten Zeitraum an die Kachel zurueckgeben
        // (Muster: PVMonitor 'yearCompare' etc.). NICHT ueber UpdateVisualizationValue()
        // direkt, sondern ueber PushMessage() - so kann ProcessHookData() dieselbe
        // Antwort fuer die eigenstaendige Webseite abfangen (siehe dort).
        if ($Ident === 'quotasLoad') {
            $req = json_decode((string) $Value, true);
            $period = in_array(($req['period'] ?? ''), ['day', 'month', 'year', 'total'], true) ? $req['period'] : 'day';
            $this->PushMessage(json_encode([
                'ok'   => true,
                'type' => 'quotasUpdate',
                'data' => $this->EnergyQuotas($period),
            ]));
            return;
        }
        // Reihenfolge nach Drag & Drop speichern (23.09.2026) - Value ist ein
        // JSON-Array von item.key-Strings. Bewusst ohne Plausibilitaets-
        // Abgleich gegen die aktuelle Geraeteliste (welche Keys es gerade
        // gibt, weiss nur die Kachel selbst) - applyCustomOrder() in
        // module.html ist robust gegen unbekannte/fehlende Keys.
        if ($Ident === 'saveNodeOrder') {
            $order = json_decode((string) $Value, true);
            if (is_array($order) && array_is_list($order) && count(array_filter($order, 'is_string')) === count($order)) {
                $this->WriteAttributeString('NodeOrder', json_encode(array_values($order)));
                $this->Render();
            }
            return;
        }
    }

    /** Antworten von RequestAction(): normal an die Kachel, ueber den WebHook (?action=) stattdessen einsammeln. */
    private ?array $hookCapture = null;

    private function PushMessage(string $json): void
    {
        if ($this->hookCapture !== null) {
            $this->hookCapture[] = $json;
            return;
        }
        $this->pushVisu($json, 'msg');
    }

    /**
     * Fuegt das "Was ist Neu"-Panel (versionsscharf dismissible) und den
     * Forum/GitHub-Hinweis (einmalig dismissible) um die statische form.json
     * herum ein, traegt die Versionsnummer ins Doku-Panel ein - exakte
     * Struktur wie InverterHubTile (Muster fuer den ganzen Verbund).
     */
    /** Verbindungsstatus PV-Prognose/Tibber (Gesundheit/Diagnose, Strompreis-Kennzahlen) - "Wert kommt automatisch". */
    private function healthSourcesStatusLines(array &$elements): string
    {
        $pvf = $this->PvfInstanceID();
        $tib = $this->TibberInstanceID();
        return $this->autoFieldLine($elements, 'PvfInstance', NRGDASH_Text::t('PV forecast (yield vs. expectation)'), (int) $this->ReadPropertyInteger('PvfInstance') === $pvf ? $pvf : 0, $pvf, NRGDASH_Text::t('the instance search'), NRGDASH_Text::t('not found - “Yield vs. forecast” does not apply.'))
            . "\n" . $this->autoFieldLine($elements, 'TibberInstance', NRGDASH_Text::t('Tibber (electricity price figures)'), (int) $this->ReadPropertyInteger('TibberInstance') === $tib ? $tib : 0, $tib, NRGDASH_Text::t('the instance search'), NRGDASH_Text::t('not found - price figures come from the BDEW guide value.'));
    }

    /** Verbindungsstatus zu Tessie (SUITE.md "Verbund-Verbindungen sichtbar machen"). */
    private function tessieStatusLine(): string
    {
        $ids = @IPS_GetInstanceListByModuleID(NRGDASH_GUID_TESSIE);
        $ids = is_array($ids) ? $ids : [];
        if (count($ids) === 0) {
            return NRGDASH_Text::t('ℹ️ No Tessie instance found - only the manual vehicle list below applies (other makes).');
        }
        if (!function_exists('TESSIE_GetVehicleState')) {
            return NRGDASH_Text::t('⚠️ Tessie instance present (%s), but the function TESSIE_GetVehicleState is missing - update Tessie; until then no automatic vehicle detection.', $this->formInstanceLabel((int) $ids[0]));
        }
        $vehicles = $this->discoverTessieVehicles();
        if (count($vehicles) === 0) {
            return NRGDASH_Text::t('⚠️ Tessie %s found, but it supplies no vehicle with a state-of-charge variable - check the vehicle and the state-of-charge data point in Tessie.', $this->formInstanceLabel((int) $ids[0]));
        }
        $parts = array_map(function ($v) {
            // zwei vollständige Fassungen statt angeklebter Satzteile
            return $v['connected']
                ? NRGDASH_Text::t('%s (state of charge #%s, plugged in)', $v['name'], $v['socID'])
                : NRGDASH_Text::t('%s (state of charge #%s)', $v['name'], $v['socID']);
        }, $vehicles);
        if (count($vehicles) === 1) {
            return NRGDASH_Text::t('🔗 Tessie: %d vehicle detected automatically - %s.', count($vehicles), implode(', ', $parts));
        }
        return NRGDASH_Text::t('🔗 Tessie: %d vehicles detected automatically - %s.', count($vehicles), implode(', ', $parts));
    }

    public function GetConfigurationForm()
    {
        $form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        if (!isset($form['elements']) || !is_array($form['elements'])) {
            $form['elements'] = [];
        }

        $this->injectVersionIntoDocPanel($form);
        // Label mit eingesetztem Wert: die Konsole findet den Text danach nicht mehr, deshalb Platzhalter %s und Übersetzung hier
        $this->setFormCaption($form['elements'], 'HookInfo', NRGDASH_Text::t('IPSView/popup: the tile also runs as a standalone web page at http://<Symcon-IP>:3777%s (auto-refresh every 30 s). In IPSView, place a WebView element on a popup page and enter this URL. Note: WebHooks can be reached on the local network without logging in.', '/hook/nrgdashtile' . $this->InstanceID));
        $this->setFormStatusLine($form['elements'], 'TessieStatus', $this->tessieStatusLine());
        $this->setFormStatusLine($form['elements'], 'HealthSourcesStatus', $this->healthSourcesStatusLines($form['elements']));
        $this->injectDeviceToggleValues($form);
        $this->injectManualLiveValues($form['elements']);
        $this->injectDiscoveryResultLabel($form);

        // Fachpanels nach der Auswahl in „Formular: Aufbau“ ordnen (SUITE.md 3a); Zweck, Neu und Doku bleiben oben, Forum und Lizenz unten
        $form['elements'] = $this->formLayoutApply($form['elements'], self::FORM_LAYOUT_PANELS);

        $banner = $this->newsBanner();
        if ($banner !== null) {
            array_unshift($form['elements'], $banner);
        }
        $purposeIntro = $this->PurposeIntro();
        if ($purposeIntro !== null) {
            array_unshift($form['elements'], $purposeIntro);
        }

        if (!@$this->ReadAttributeBoolean(self::ATTR_REVIEW_HINT_GONE)) {
            $form['elements'][] = [
                'type' => 'ExpansionPanel', 'name' => 'ReviewHint', 'expanded' => true,
                'caption' => '💬  Feedback in the Symcon forum',
                'items' => [
                    ['type' => 'Label', 'caption' => 'NRGDashboard is beta — feedback, bugs and wishes are explicitly welcome in the forum thread.'],
                    ['type' => 'Button', 'caption' => 'To the forum thread', 'onClick' => "echo '" . self::FORUM_URL . "';", 'link' => true],
                    ['type' => 'Button', 'caption' => 'Got it – do not show again', 'onClick' => 'NRGDASH_DismissReviewHint($id);'],
                ],
            ];
        }
        $form['elements'][] = $this->LicenseHint();

        return json_encode($form);
    }

    /**
     * Rohwert-Zeilen unter den manuellen Datenpunkten (19.10.2026, Forum-Fund
     * AKL): Einsteiger mit eigenen Variablen sehen den aktuellen Wert MIT
     * Vorzeichen und wie das Dashboard ihn nach dem Invertieren deutet, plus
     * eine Plausibilitaetspruefung der berechneten Hauslast (Solar - Netz +
     * Batterie, dieselbe Rechnung wie die Kachel). Rein anzeigend; liest den
     * gespeicherten Stand der Property-Auswahl.
     */
    private function injectManualLiveValues(array &$elements): void
    {
        $w = function (int $id): ?float {
            return $id > 0 ? $this->resolveVariableValue($id) : null;
        };
        $fmt = function (float $v): string {
            return ($v > 0 ? '+' : ($v < 0 ? '−' : '')) . $this->FmtWWithUnit(abs($v));
        };
        $pvId = $this->readIntProperty('ManualPvID', 0);
        $gridId = $this->readIntProperty('ManualGridID', 0);
        $batId = $this->readIntProperty('ManualBatID', 0);
        // Nicht existierende Variablen (z. B. ID 1 nach Leeren des Feldes) wie ein leeres Feld behandeln: keine Meldung "Keinen Wert gelesen"
        $pvId = ($pvId > 0 && @IPS_VariableExists($pvId)) ? $pvId : 0;
        $gridId = ($gridId > 0 && @IPS_VariableExists($gridId)) ? $gridId : 0;
        $batId = ($batId > 0 && @IPS_VariableExists($batId)) ? $batId : 0;
        $pv = $w($pvId);
        $grid = $w($gridId);
        $bat = $w($batId);
        $gridInv = $this->readBoolProperty('ManualGridInvert');
        $batInv = $this->readBoolProperty('ManualBatInvert');
        $gridEff = ($grid !== null) ? ($gridInv ? -$grid : $grid) : null;
        $batEff = ($bat !== null) ? ($batInv ? -$bat : $bat) : null;

        $line = '';
        if ($pvId > 0) {
            $line = ($pv === null) ? NRGDASH_Text::t('No value read - check the variable.') : NRGDASH_Text::t('Currently %s - solar expects generation as a positive value.', $fmt($pv));
            if ($pv !== null && $pv < 0) {
                $line .= ' ' . NRGDASH_Text::t('⚠️ Negative: generation is usually delivered as a positive value, check the variable.');
            }
        }
        $this->setFormStatusLine($elements, 'ManualPvLive', $line);

        $line = '';
        if ($gridId > 0) {
            if ($grid === null) {
                $line = NRGDASH_Text::t('No value read - check the variable.');
            } else {
                $dir = ($gridEff > 0) ? NRGDASH_Text::t('feed-in') : (($gridEff < 0) ? NRGDASH_Text::t('grid import') : NRGDASH_Text::t('neither import nor feed-in'));
                $now = $gridInv ? NRGDASH_Text::t('%s → inverted %s', $fmt($grid), $fmt($gridEff)) : $fmt($grid);
                $line = NRGDASH_Text::t('Currently %s = %s. Expected: + feed-in, − import. If your source counts import as plus (e.g. many reading heads), switch “invert” on.', $now, $dir);
            }
        }
        $this->setFormStatusLine($elements, 'ManualGridLive', $line);

        $line = '';
        if ($batId > 0) {
            if ($bat === null) {
                $line = NRGDASH_Text::t('No value read - check the variable.');
            } else {
                $dir = ($batEff > 0) ? NRGDASH_Text::t('discharging') : (($batEff < 0) ? NRGDASH_Text::t('charging') : NRGDASH_Text::t('idle'));
                $now = $batInv ? NRGDASH_Text::t('%s → inverted %s', $fmt($bat), $fmt($batEff)) : $fmt($bat);
                $line = NRGDASH_Text::t('Currently %s = %s. Expected: + discharging, − charging. Compare with the display of your storage and reverse the direction with “invert” if necessary.', $now, $dir);
            }
        }
        $this->setFormStatusLine($elements, 'ManualBatLive', $line);

        $line = '';
        $houseId = $this->readIntProperty('ManualHouseID', 0);
        if ($houseId > 0) {
            // Ein echter Hauslastzaehler ersetzt die Berechnung; eine ungueltige ID wird ignoriert (siehe discoverManualCore())
            if (!@IPS_VariableExists($houseId)) {
                $line = NRGDASH_Text::t('⚠️ Variable #%d is entered as house load meter, but it is invalid or no longer exists and is ignored; the house load is calculated. Clear the field (cross next to the selection) or choose an existing variable.', $houseId);
            } else {
                $hv = $this->resolveVariableValue($houseId);
                $line = NRGDASH_Text::t('House load comes from the entered meter #%d (%s), currently %s - the calculation solar − grid + battery is then not used.', $houseId, @IPS_GetName($houseId), $hv === null ? NRGDASH_Text::t('no value') : $fmt($hv));
            }
        } elseif ($pv !== null && $gridEff !== null) {
            $house = $pv - $gridEff + ($batEff ?? 0.0);
            if ($house <= 0 && $pv > 50) {
                $line = NRGDASH_Text::t('⚠️ Calculated house load %s (solar %s − grid %s + battery %s) - with generation running this is implausible. A source may be missing (for example an unmeasured inverter or generator whose power ends up in the battery but not in the solar total), or a direction does not match the raw values above. Please check sources and signs.',
                    $fmt($house), $fmt($pv), $fmt($gridEff), $fmt($batEff ?? 0.0));
            } else {
                $line = NRGDASH_Text::t('Calculated house load currently %s (solar − grid + battery).', $fmt($house));
            }
        }
        $this->setFormStatusLine($elements, 'ManualHouseCheck', $line);
    }

    /**
     * Kurznamen der Panels in der Liste „Formular: Aufbau“: FormLayout übersetzt die Panel-Caption bis zur ersten Klammer selbst
     * (NRGDASH_Text::t). Die Quelltexte stehen hier, damit der Prüfstand sie als benutzt sieht.
     */
    private function formLayoutPanelShortNames(): array
    {
        return [NRGDASH_Text::t('Manual data points'), NRGDASH_Text::t('More consumers'), NRGDASH_Text::t('Health / diagnostics')];
    }

    /** Knopf „Auf Standard zurücksetzen“ im Panel „Formular: Aufbau“ (setzt nur die Liste im offenen Formular; gespeichert wird per „Übernehmen“). */
    public function ResetFormLayout(): string
    {
        return $this->formLayoutReset(__DIR__ . '/form.json', self::FORM_LAYOUT_PANELS);
    }

    private function formLayoutResetFunction(): string
    {
        return 'NRGDASH_ResetFormLayout';
    }

    private function injectVersionIntoDocPanel(array &$form): void
    {
        $lib = @IPS_GetLibrary('{8D4E7A2C-1F6B-4C93-A5D8-3E9F1B6C7D02}');
        $verTxt = (is_array($lib) && isset($lib['Version']))
            ? NRGDASH_Text::t('ℹ️ NRGDashboard version %s (build %s)', $lib['Version'], $lib['Build'] ?? '?')
            : 'ℹ️ NRGDashboard';
        foreach ($form['elements'] as &$el) {
            // Panel über den Namen finden, nie über die (übersetzte) Caption
            if (($el['type'] ?? '') === 'ExpansionPanel' && ($el['name'] ?? '') === 'PanelDoc') {
                array_unshift($el['items'], ['type' => 'Label', 'caption' => $verTxt]);
                return;
            }
        }
        unset($el);
    }

    /**
     * Einheitliche Verbund-Status-Kopfzeile (SUITE.md "Einheitliche
     * Verbund-Status-Kopfzeile", 20.08.2026, Referenz EMS::
     * getDiscoverySummaryLine()) - EINE Zeile Icon+Zahl+Zeitstempel, kein
     * Aufzaehlungssatz. Nutzt den persistierten Stand (DeviceCache/
     * LastDiscoveryTs), damit ein erneutes OEFFNEN des Formulars den
     * letzten Suchlauf zeigt, nicht nur ein frischer Klick auf den Button.
     */
    private function getDiscoverySummaryLine(): string
    {
        $ts = (int) $this->ReadAttributeInteger('LastDiscoveryTs');
        if ($ts === 0) {
            return NRGDASH_Text::t('ℹ️ Not searched yet — press the button above.');
        }
        $devices = json_decode((string) $this->ReadAttributeString('DeviceCache'), true) ?: [];
        $count = count($devices);
        $icon = $count > 0 ? '✅' : '⚠️';
        // Einzahl/Mehrzahl als zwei vollständige Sätze (deutsch gleich)
        if ($count === 1) {
            return NRGDASH_Text::t('%s %d device found (last checked at %s).', $icon, $count, date('H:i:s', $ts));
        }
        return NRGDASH_Text::t('%s %d devices found (last checked at %s).', $icon, $count, date('H:i:s', $ts));
    }

    private function injectDiscoveryResultLabel(array &$form): void
    {
        foreach ($form['elements'] as &$el) {
            if (($el['name'] ?? '') === 'DiscoveryResult') {
                $el['caption'] = $this->getDiscoverySummaryLine();
                return;
            }
        }
        unset($el);
    }

    /**
     * Stabiler Schluessel je Geraet ueber Discovery-Laeufe hinweg (fuer die
     * Zuordnung "war diese Zeile schon mal da, was hatte der Nutzer
     * eingestellt"). Bewusst NICHT die powerID - die kann sich bei manchen
     * Quellen aendern, Quelle+Instanz+Rolle+Bezeichnung ist stabiler.
     */
    /**
     * Normalisiert unterschiedliche function-Bezeichnungen fuer dieselbe
     * Geraeteart auf einen gemeinsamen Schluessel (Muster: CONSUMER_TYPE_MAP
     * in module.html, hier fuer die Dubletten-Erkennung zwischen Hub-Quellen
     * und InverterHubTiles Uebergangs-Consumers gebraucht). ChargerHub liefert
     * z.B. 'charger', ein manueller Tile-Eintrag 'wallbox' - beides dieselbe
     * Kategorie.
     */
    private function normalizeDeviceCategory(string $function): string
    {
        $map = [
            'charger' => 'wallbox', 'vehicle' => 'wallbox',
            'wallbox1' => 'wallbox', 'wallbox2' => 'wallbox', 'wallbox3' => 'wallbox',
            'wallbox4' => 'wallbox', 'wallbox5' => 'wallbox',
            'hotwater' => 'boiler', 'aircon' => 'ac', 'ventilation' => 'vent', 'pool' => 'poolpump',
        ];
        return $map[$function] ?? $function;
    }

    /**
     * Discovery-stabiler Geraeteschluessel. Seit 11.09.2026 (Dietmar,
     * Entscheidung "c") OHNE Label: der alte Schluessel
     * quelle|instanz|funktion|label wurde durch jede Umbenennung an der
     * Quelle ungueltig - die gespeicherte Ausblendung verwaiste, das Geraet
     * galt als neu und stand wieder sichtbar in der Kachel ("obwohl ich
     * ... mehrfach deaktiviert habe, wird er immer wieder aktiviert").
     * Jetzt quelle|instanz|funktion|p<powerID> - die powerID ist die
     * eigentliche Identitaet des Geraets und ueberlebt jede Umbenennung;
     * bei zwei gleichartigen Kanaelen derselben Instanz bleibt sie
     * eindeutig, wo das Label es nicht zwingend war. Ohne powerID (reine
     * Energie-/Manuell-Eintraege) faellt der Schluessel auf l<label>
     * zurueck. Alte Schluessel werden lesend migriert, siehe overrideFor().
     */
    private function deviceKey(array $d): string
    {
        $pid = (int) ($d['powerID'] ?? 0);
        $tail = $pid > 0 ? 'p' . $pid : 'l' . (string) ($d['label'] ?? '');
        return ($d['source'] ?? '') . '|' . ($d['instanceID'] ?? 0) . '|' . ($d['function'] ?? '') . '|' . $tail;
    }

    /** Alter Schluessel (bis 0.9.15, mit Label) - nur noch fuer die Migration. */
    private function legacyDeviceKey(array $d): string
    {
        return ($d['source'] ?? '') . '|' . ($d['instanceID'] ?? 0) . '|' . ($d['function'] ?? '') . '|' . ($d['label'] ?? '');
    }

    /**
     * Gespeicherte Nutzer-Einstellung (Enabled/Name) fuer ein Geraet -
     * mit lesender Migration alter Schluessel, damit KEINE bestehende
     * Ausblendung durch den Formatwechsel verloren geht:
     *   1. neuer Schluessel (quelle|instanz|funktion|p<powerID>),
     *   2. alter Schluessel (mit Label, wie bis 0.9.15 gespeichert),
     *   3. Praefix quelle|instanz|funktion| trifft GENAU EINE gespeicherte
     *      Zeile (Geraet wurde an der Quelle umbenannt) - bei mehreren
     *      Treffern bewusst KEIN Raten, dann gilt die Vorgabe "sichtbar".
     * Es wird nichts zurueckgeschrieben: die Formularliste gibt beim
     * naechsten Oeffnen bereits die neuen Schluessel aus, das Speichern
     * durch den Nutzer persistiert sie - kein Property-Schreiben ausserhalb
     * des regulaeren Speicherns.
     */
    private function overrideFor(array $d, array $overrides): ?array
    {
        $key = $this->deviceKey($d);
        if (isset($overrides[$key])) {
            return $overrides[$key];
        }
        $legacy = $this->legacyDeviceKey($d);
        if (isset($overrides[$legacy])) {
            return $overrides[$legacy];
        }
        $prefix = ($d['source'] ?? '') . '|' . ($d['instanceID'] ?? 0) . '|' . ($d['function'] ?? '') . '|';
        $hit = null;
        foreach ($overrides as $k => $o) {
            if (strpos($k, $prefix) === 0) {
                if ($hit !== null) {
                    return null; // mehrdeutig - nicht raten
                }
                $hit = $o;
            }
        }
        return $hit;
    }

    /**
     * Liest die gespeicherte Sichtbarkeits-Liste (Key->Enabled). Fehlt ein
     * Schluessel (neues Geraet, erste Suche), gilt konservativ sichtbar=true
     * - Ausblenden ist eine bewusste Nutzerentscheidung, kein Vorgabezustand.
     */
    /**
     * Liest die gespeicherten Nutzer-Overrides je Geraet (Key -> Enabled +
     * optionaler Name). "Name" leer = Vorgabe-Bezeichnung der Quelle
     * verwenden (Muster: InverterHubTiles Consumers-Liste, "Bezeichnung
     * leer = Vorgabe der Art").
     */
    private function deviceOverrideMap(): array
    {
        $rows = json_decode($this->readStringProperty('DeviceVisibility', '[]'), true);
        $map = [];
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (is_array($row) && isset($row['Key'])) {
                    $map[$row['Key']] = [
                        'enabled' => !empty($row['Enabled']),
                        'name'    => trim((string) ($row['Name'] ?? '')),
                        'group'   => trim((string) ($row['Group'] ?? '')),
                    ];
                }
            }
        }
        return $map;
    }

    private function deviceVisibilityMap(): array
    {
        $map = [];
        foreach ($this->deviceOverrideMap() as $key => $o) {
            $map[$key] = $o['enabled'];
        }
        return $map;
    }

    /**
     * Befuellt die "Automatisch gefundene Geräte"-Liste im Formular frisch
     * aus dem letzten Discovery-Stand (Muster: Tessie VisibleVars) - Rolle/
     * ID/Quelle sind reine Anzeige und werden NIE aus der Property gelesen
     * (Store-Review-Regel), nur "Enabled"/"Name" werden aus der vorherigen
     * Einstellung uebernommen, gematcht ueber deviceKey().
     */
    private function deviceToggleRows(): array
    {
        $overrides = $this->deviceOverrideMap();
        $rows = [];
        $seen = [];
        // Geraete im Bestand plus die Geraete, die als Mitglied in einer Gruppe stecken (sonst koennte man sie dort nie wieder herausnehmen)
        $candidates = json_decode((string) $this->ReadAttributeString('GroupCandidates'), true);
        $all = array_merge($this->GetDevices(), is_array($candidates) ? $candidates : []);
        foreach ($all as $d) {
            $key = $this->deviceKey($d);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            // overrideFor() migriert alte (label-basierte) Schluessel lesend;
            // die Zeile traegt bereits den NEUEN Schluessel, das naechste
            // Speichern durch den Nutzer schreibt ihn dauerhaft.
            $o = $this->overrideFor($d, $overrides) ?? ['enabled' => true, 'name' => '', 'group' => ''];
            $instanceID = (int) ($d['instanceID'] ?? 0);
            $rows[] = [
                'Key'      => $key,
                'Enabled'  => $o['enabled'],
                'Name'     => $o['name'],
                'Group'    => (string) ($o['group'] ?? ''),
                'GroupDefault' => ($d['source'] ?? '') === 'group' ? '' : substr(trim((string) ($d['groupName'] ?? '')), 0, 60),
                'Rolle'    => $d['function'] ?? '?',
                'ID'       => (int) ($d['powerID'] ?? 0),
                'Quelle'   => $d['source'] ?? '?',
                // Instanzbezeichnung (z. B. "InverterHub WR1 (GoodWe)") - bei
                // mehreren gleichartigen Partnerinstanzen (z. B. 2 MeterHub-
                // Zaehler mit Rolle "grid") sonst nicht unterscheidbar, welche
                // Zeile zu welchem physischen Geraet gehoert.
                'Instanz'  => $instanceID > 0 && @IPS_InstanceExists($instanceID)
                    ? IPS_GetName($instanceID)
                    : '',
            ];
        }
        return $rows;
    }

    /** Setzt die Zeilen der Geraeteliste in das frisch gebaute Formular. */
    private function injectDeviceToggleValues(array &$form): void
    {
        $rows = $this->deviceToggleRows();
        $walk = function (array &$elements) use (&$walk, $rows) {
            foreach ($elements as &$el) {
                if (!is_array($el)) {
                    continue;
                }
                if (($el['name'] ?? '') === 'DeviceVisibility') {
                    $el['values'] = $rows;
                }
                if (isset($el['items']) && is_array($el['items'])) {
                    $walk($el['items']);
                }
            }
            unset($el);
        };
        $walk($form['elements']);
    }

    /**
     * "Wozu dieses Modul?" (SUITE.md "Einheitliche Formular-Optik" Punkt 0) -
     * ganz oben, VOR dem News-Panel, einmalig dismissible.
     */
    private function PurposeIntro(): ?array
    {
        if ($this->ReadAttributeBoolean('PurposeIntroGone')) {
            return null;
        }
        return [
            'type' => 'ExpansionPanel', 'name' => 'PurposeIntroPanel', 'expanded' => true,
            'caption' => '👋  What is this module for?',
            'items' => [
                ['type' => 'Label', 'caption' => 'NRGDashboard shows the complete energy flow of your installation - PV, battery, grid, house consumption, wallboxes and other consumers - live as one single animated tile.'],
                ['type' => 'Label', 'caption' => 'The benefit: see at a glance where the electricity is coming from right now and where it is flowing, without having to link a single variable yourself - all devices are found automatically through the contracts of the partner modules.'],
                ['type' => 'Label', 'caption' => 'In addition, NRGDashboardMap shows the same devices spatially as a 3D map, and NRGDashboardTopology the health of the entire NRG-Stack federation.'],
                ['type' => 'Button', 'caption' => 'Got it – do not show again', 'onClick' => 'NRGDASH_AckPurposeIntro($id);'],
            ],
        ];
    }

    /**
     * "Was ist Neu"-Banner: erscheint nach einem Update (Attribut SeenNews
     * startet leer), bis der Nutzer "Verstanden" klickt - zeigt NUR die
     * Versionen, die NEUER sind als die zuletzt bestaetigte (Dietmar,
     * 23.09.2026: "nur die Neuerungen zwischen der zuletzt verwendeten und
     * der nun installierten Version"), gruppiert nach Version.
     */
    private function newsBanner(): ?array
    {
        $seen = (string) @$this->ReadAttributeString('SeenNews');
        $pending = [];
        foreach (self::NEWS_VERSIONS as $ver => $lines) {
            if ($seen === '' || version_compare($ver, $seen, '>')) {
                $pending[$ver] = $lines;
            }
        }
        if (count($pending) === 0) {
            return null;
        }
        uksort($pending, 'version_compare');
        $items = [['type' => 'Label', 'caption' => '🆕 New since the version you last saw — please take a quick look and check your settings if needed:']];
        $multi = count($pending) > 1;
        foreach ($pending as $ver => $lines) {
            if ($multi) {
                $items[] = ['type' => 'Label', 'caption' => NRGDASH_Text::t('Version %s:', $ver)];
            }
            foreach ($lines as $line) {
                $items[] = ['type' => 'Label', 'caption' => '• ' . NRGDASH_Text::t($line)];
            }
        }
        $items[] = ['type' => 'Button', 'caption' => 'Got it – do not show again', 'onClick' => 'NRGDASH_AckNews($id);'];
        $latest = array_key_last($pending);
        return ['type' => 'ExpansionPanel', 'name' => 'NewsPanel', 'caption' => NRGDASH_Text::t('🆕 New up to version %s', $latest), 'expanded' => true, 'items' => $items];
    }

    // Eigene Modul-GUID (14.09.2026, "geteiltes Ausblenden ueber
    // Geschwister-Instanzen") - fuer die Geschwistersuche unten, NICHT
    // fuer die Discovery anderer Verbund-Module (dafuer stehen eigene
    // GUID-Konstanten je Partnermodul).
    private const SELF_MODULE_GUID = '{6B2F8C41-9E3A-4D6B-8F1C-5A7D9E2B4C61}';

    /**
     * Ruft dieselbe (parameterlose) Methode auf jeder anderen Instanz
     * DESSELBEN Kachel-Moduls auf - "Was ist Neu"/Review-Hinweis gelten
     * pro Modul, nicht pro Instanz, ein Nutzer mit mehreren Instanzen
     * (z. B. Wohnhaus + Demo) soll sie nur einmal bestaetigen muessen.
     * $propagate=false auf der Geschwister-Seite verhindert, dass diese
     * ihrerseits wieder alle anderen (inkl. uns) anstoesst - keine
     * Rekursion, ein Durchlauf pro Klick.
     */
    /**
     * Ruft eine reine "Uebernehmen"-Methode (kein $propagate-Flag mehr,
     * MeterHub/EMS-Verfeinerung 14.09.2026: getrennte Funktionen statt
     * Prozessmerker schliessen Ping-Pong STRUKTURELL aus, nicht nur durch
     * Konvention) auf jeder anderen Instanz DESSELBEN Kachel-Moduls auf.
     * try/catch(\Throwable) statt @ (EMS/MeterHub-Fund): @ haelt keinen
     * Fatal Error auf - eine defekte Geschwister-Instanz durfte sonst
     * nicht die ganze Kette (und die eigene Aktion) mitreissen.
     */
    private function propagateDismiss(string $applyMethod): void
    {
        foreach (@IPS_GetInstanceListByModuleID(self::SELF_MODULE_GUID) as $sib) {
            $sib = (int) $sib;
            if ($sib === $this->InstanceID || !@IPS_InstanceExists($sib)) {
                continue;
            }
            $fn = 'NRGDASH_' . $applyMethod;
            if (!function_exists($fn)) {
                continue;
            }
            try {
                call_user_func($fn, $sib);
            } catch (\Throwable $e) {
                $this->SendDebug(__FUNCTION__, NRGDASH_Text::t('Propagation to instance #%d (%s) failed: %s', $sib, $applyMethod, $e->getMessage()), 0);
            }
        }
    }

    /** Konsolen-Gegenstueck zur WebFront-Dismiss-Tour - fuer den Fall, dass
     *  ein Nutzer sich die Feinheiten nochmal zeigen lassen will. */
    public function ResetTour(): string
    {
        $this->WriteAttributeBoolean('TourSeen', false);
        // Store-Checkliste Punkt 13 (13.09.2026): der Button gab bisher keine
        // sichtbare Rueckmeldung in der Konsole - die Wirkung zeigte sich nur
        // beim naechsten Oeffnen der WebFront-Kachel.
        return NRGDASH_Text::t('✅ The tour will be shown again the next time the tile is opened.');
    }

    /**
     * Durchsucht alle installierten Partnerinstanzen und normalisiert deren
     * *_GetFunctions-Verträge auf ein gemeinsames Geräte-Schema. Ergebnis
     * wird gecacht (Attribut DeviceCache), damit die Kachel nicht bei jedem
     * Rendern erneut alle Instanzen abfragen muss.
     */
    public function Discover(): array
    {
        $devices = [];
        $this->partnerNotReady = false;
        $this->duplicatesSkipped = 0;

        // Isolierter Demo-Modus (03.09.2026, Dietmar: "die Summe aller
        // Ströme sind natürlich nicht logisch") - eine reine Vorstellungs-
        // Instanz braucht ein in sich stimmiges Bild, keine Mischung aus
        // echten Live-Messwerten und erfundenen Verbrauchern. Bei aktivem
        // Schalter wird JEDE automatische Geraete-Erkennung uebersprungen
        // (kein Zugriff auf reale Hub-Module) - Netz/PV/Batterie/Haus kommen
        // dann ausschliesslich aus den ohnehin vorhandenen manuellen
        // Kern-Feldern (discoverManualCore(), fuer Haushalte ganz ohne
        // Hub-Modul gedacht) weiter unten; Rest von Discover() (Caching,
        // Live-Abonnements, Status) laeuft unveraendert weiter.
        $demoIsolated = $this->readBoolProperty('DemoIsolated', false);

        // Jede Quelle einzeln einsammeln UND sofort auf stille Vertragsbrueche
        // pruefen (checkSourceCoverage) - Verbund-Zielbild "Zuverlaessigkeit
        // ohne KI-Krücke" (SUITE.md, 27.07.2026): genau das haette den realen
        // Fall vom 27.07.2026 (IHUB_GetFunctions liefert ein Objekt statt der
        // erwarteten Liste, PV/Batterie/Netz fielen dadurch still raus)
        // automatisch im Log gemeldet, statt erst durch eine Live-Sitzung beim
        // Nutzer aufzufallen. Ein Endnutzer hat keine Sitzung, die das nachtraeglich
        // repariert.
        if (!$demoIsolated) {
        $inverterHub = $this->discoverInverterHub();
        $this->checkSourceCoverage('InverterHub', NRGDASH_GUID_INVERTERHUB, count($inverterHub));
        $devices = array_merge($devices, $inverterHub);

        // Architektur-Korrektur (Dietmar, 27.07.2026): InverterHubTile ist
        // eine ABLOESENDE Kachel, kein Dauerbestandteil des Verbunds - sie
        // "wird verschwinden, weil wir keine 2 gleichen Panels brauchen".
        // IHUBTILE_GetConsumers/GetHouseLoad duerfen deshalb KEINE dauerhafte
        // Abhaengigkeit sein, nur ein Uebergangs-Lueckenfueller fuer das, was
        // sonst nirgends herkommt. Die permanenten Hub-Module (MeterHub,
        // ChargerHub, HeishaMon) laufen deshalb jetzt IMMER direkt, nicht nur
        // als Rueckfall - wer InverterHubTile spaeter loescht, verliert
        // dadurch nichts, was ueber ein eigenes Hub-Modul verfuegbar ist.
        $meterHub = $this->discoverListContract(NRGDASH_GUID_METERHUB, 'MHUB_GetFunctions', 'meterhub');
        $this->checkSourceCoverage('MeterHub', NRGDASH_GUID_METERHUB, count($meterHub));
        $devices = array_merge($devices, $meterHub);

        $devices = array_merge($devices, $this->discoverListContract(
            NRGDASH_GUID_METERHUBV, 'MHUBV_GetFunctions', 'meterhub'
        ));

        // MeterHubEstimate ("Schaetzzaehler", MeterHub 0.41.0, EMS-Hinweis 20.11.2026): nur Anzeige, nie Messwert
        $devices = array_merge($devices, $this->discoverEstimateMeters());

        $heishaMon = $this->discoverHeishaMon();
        $this->checkSourceCoverage('HeishaMon', NRGDASH_GUID_HEISHAMON, count($heishaMon));
        $devices = array_merge($devices, $heishaMon);

        // Weitere Waermepumpen-Quellen (25.09.2026, Forum-Fund ArMu/Lütfü,
        // gemeldet von der WPHub-Sitzung) - dieselbe standardisierte
        // function/label-Vertragsform wie MeterHub/ChargerHub, deshalb ueber
        // denselben discoverListContract()-Pfad wie diese, nicht ueber die
        // HeishaMon-Sonderuebersetzung (die liegt an Heishas abweichendem
        // Type/Caption-Vokabular, siehe discoverHeishaMon()-Kommentar).
        foreach ([
            NRGDASH_GUID_WPHUB       => ['WPHUB_GetFunctions', 'WPHub'],
            NRGDASH_GUID_WPMODBUSHUB => ['WPMBHUB_GetFunctions', 'WPModbusHub'],
            NRGDASH_GUID_WPMODBUSGW  => ['WPMBGW_GetFunctions', 'WPModbusGateway'],
            NRGDASH_GUID_SAMSUNGEHS  => ['SAMEHS_GetFunctions', 'SamsungEhs'],
            NRGDASH_GUID_WPBSBLAN    => ['WPBSBL_GetFunctions', 'WPBsbLan'],
            // WPEEBUSHub (09.11.2026, EMS-Meldung): Waermepumpe ueber EEBUS,
            // heatpump-Vertrag 1.17 mit function/label-Listenfeldern.
            NRGDASH_GUID_WPEEBUSHUB  => ['WPEEB_GetFunctions', 'WPEEBUSHub'],
        ] as $guid => [$fn, $label]) {
            $found = $this->discoverListContract($guid, $fn, 'heatpump');
            // Abdeckung VOR dem Doppelungsfilter pruefen: eine durchgereichte,
            // schon ueber HeishaMon bekannte Waermepumpe ist kein Fehlfund.
            $this->checkSourceCoverage($label, $guid, count($found));
            // Dieselbe Waermepumpe nie doppelt: WPHub & Co. koennen eine
            // HeishaMon-Anlage nur durchreichen (managedBy), deren powerID
            // schon ueber HeishaMon im Energiefluss steht.
            $have = [];
            foreach ($devices as $dv) {
                if (($dv['function'] ?? '') === 'heatpump' && (int) ($dv['powerID'] ?? 0) > 0) {
                    $have[(int) $dv['powerID']] = true;
                }
            }
            $found = array_values(array_filter($found, static function ($e) use ($have) {
                $pid = (int) ($e['powerID'] ?? 0);
                return !($pid > 0 && isset($have[$pid]));
            }));
            $devices = array_merge($devices, $found);
        }

        // Waermepumpen anderer Autoren (0.14.2): allgemeine Vertragssuche, nur Anzeige
        $devices = array_merge($devices, $this->discoverForeignHeatpumps($devices));

        $chargerHub = $this->discoverListContract(NRGDASH_GUID_CHARGERHUB, 'CHUB_GetFunctions', 'chargerhub');
        $this->checkSourceCoverage('ChargerHub', NRGDASH_GUID_CHARGERHUB, count($chargerHub));
        $devices = array_merge($devices, $chargerHub);

        // OCPPHub (30.08.2026) - Geschwistermodul zu ChargerHub (OCPP statt
        // Modbus), feldgleicher Vertrag (contractVersion 1.1: liefert die
        // eigene Ladepunkt-instanceID je Eintrag mit, NICHT die des
        // aufrufenden Splitters - siehe normalizeEntry()).
        $ocppHub = $this->discoverListContract(NRGDASH_GUID_OCPPHUB, 'OHUB_GetFunctions', 'ocpphub');
        $this->checkSourceCoverage('OCPPHub', NRGDASH_GUID_OCPPHUB, count($ocppHub));
        $devices = array_merge($devices, $ocppHub);

        // ChargerEEBUSHub (09.11.2026, EMS-Meldung): Wallbox ueber EEBUS,
        // charger-Vertrag 1.12, feldgleich CHUB/OHUB. Eigene Quelle, weil die
        // CHUB-spezifischen Aufrufe (controlOwner) nur fuer 'chargerhub' gelten.
        $eebusCharger = $this->discoverListContract(NRGDASH_GUID_CHARGEREEBUSHUB, 'CHEEB_GetFunctions', 'eebuscharger');
        $this->checkSourceCoverage('ChargerEEBUSHub', NRGDASH_GUID_CHARGEREEBUSHUB, count($eebusCharger));
        $devices = array_merge($devices, $eebusCharger);

        // Wallboxen anderer Autoren (Fremdanbindung, SUITE.md, EMS-Hinweis 21.11.2026): allgemeine Suche ueber den Vertrag, nur Anzeige
        $devices = array_merge($devices, $this->discoverForeignChargers($devices));

        // IHUBTILE_GetConsumers NUR noch fuer Eintraege, die durch KEINE der
        // permanenten Quellen oben abgedeckt sind (z.B. eine manuell in der
        // Kachel eingetragene Klimaanlage ohne eigenes Hub-Modul). Abgleich
        // NICHT per Label (unzuverlaessig - z.B. traegt HeishaMon selbst
        // "HeishaMon" als Label ein, waehrend Dietmars manueller Eintrag in
        // InverterHubTile "Wärmepumpe" heisst - beide function=heatpump,
        // unterschiedliches Label, live als Dublette aufgefallen). Stattdessen:
        // ein Tile-Eintrag gilt als bereits abgedeckt, wenn ein Geraet
        // DERSELBEN normalisierten Kategorie schon von einer echten Hub-Quelle
        // (MeterHub/ChargerHub/HeishaMon) kommt - unabhaengig vom Label und
        // unabhaengig davon, ob der function-Wert wortgleich ist (charger vs.
        // wallbox meinen dieselbe Geraeteart).
        $tileConsumers = $this->discoverInverterHubTileConsumers();
        $realHubSources = ['meterhub', 'heishamon', 'chargerhub'];
        $coveredCategories = [];
        foreach ($devices as $d) {
            if (in_array($d['source'] ?? '', $realHubSources, true)) {
                $coveredCategories[] = $this->normalizeDeviceCategory($d['function'] ?? '');
            }
        }
        foreach ($tileConsumers as $entry) {
            if (!in_array($this->normalizeDeviceCategory($entry['function'] ?? ''), $coveredCategories, true)) {
                $devices[] = $entry;
            }
        }

        $devices = array_merge($devices, $this->discoverTessie());
        } // !$demoIsolated

        // Manuelle Konfiguration IMMER zusaetzlich auswerten (kein Hub-Modul
        // vorausgesetzt) - fuer Haushalte ganz ohne InverterHub/MeterHub/etc.
        $devices = array_merge($devices, $this->discoverManualCore());
        $devices = array_merge($devices, $this->discoverManualConsumers());

        // Echter Hauslast-Zaehler: eigene manuelle Konfiguration hat Vorrang;
        // IHUBTILE_GetHouseLoad ist nur der Uebergangs-Lueckenfueller, solange
        // Dietmar den echten Zaehler noch nicht selbst in "Manuelle
        // Datenpunkte" > "Echter Hauslastzähler" eingetragen hat.
        $hasManualHouse = (bool) array_filter($devices, function (array $d) {
            return ($d['function'] ?? '') === 'house';
        });
        if (!$hasManualHouse && !$demoIsolated) {
            $devices = array_merge($devices, $this->discoverInverterHubTileHouseLoad());
        }

        // Generische Redundanz-Erkennung ueber ALLE bis hierhin gefundenen
        // Geraete (nicht nur den urspruenglichen Waermepumpen-Einzelfall) -
        // laeuft bei jedem Discover(), also alle 5 Minuten neu, nicht nur
        // beim ersten Scan.
        // REIHENFOLGE (Dietmar, 11.09.2026, Solarpark: "Obwohl ich nach 1.
        // vorgegangen bin, rechnet er die 2 NAPs nicht zusammen!"): Gruppen
        // ZUERST aufloesen und enthaltene Wurzeln ausblenden, DANACH erst
        // Redundanz/Netzknoten zusammenlegen. Umgekehrt (bis 0.9.22) hat die
        // Redundanz-Erkennung zwei getrennte Netzverknuepfungspunkte (3,19 vs
        // 2,47 MW, 22 % < 25 % Toleranz) als "dieselbe Last" gefaltet und
        // collapseToSingleGrid() den Netz-Sammelzaehler neben den NAPs
        // behandelt - bevor die Kachel wusste, dass beide NAPs in genau
        // diesem Sammelzaehler stecken.

        // Aufschachteln (03.09.2026): Mitglieder eines Sammelzaehlers auf EINE
        // Normalform bringen (MeterHubVirtual-Vertrag 1.3 'members' bzw.
        // verschachtelte 'Members' manueller Verbraucher) und je Mitglied
        // vermerken, ob es selbst wieder Mitglieder hat - die Kachel zeigt
        // dafuer ein Zaehler-Badge und erlaubt den Klick in die naechste Ebene.
        $devices = array_map(function (array $d) { return $this->attachMembers($d); }, $devices);

        // Gruppen ueber den Gruppennamen (0.16.0): Geraete mit gleichem Namen werden ein Knoten mit berechneter Summe
        $devices = $this->applyDeviceGroups($devices);

        // Ebene-1-Bereinigung (Dietmar, 11.09.2026): Wurzeln, die als
        // positives Mitglied in einem anderen Sammelknoten stecken, gehoeren
        // eine Ebene tiefer - nicht zusaetzlich neben ihn (Doppelzaehlung).
        $devices = $this->hideRootsContainedInGroups($devices);

        $devices = $this->mergeRedundantSources($devices);

        // Genau EIN Netzknoten (Dietmar, 11.09.2026, Entscheidung "a"): "es
        // darf im Energiefluss nie mehr als einen Grid Zaehler geben und der
        // muss auch die Sache mit dem Preis abbilden". Die Redundanz-
        // Erkennung oben laesst verzoegerte Zaehler stehen, sobald der
        // Cluster schon Primaer+Fallback hat - hier werden ALLE uebrigen
        // grid-Wurzeln an den echtzeitfaehigsten gehaengt.
        $devices = $this->collapseToSingleGrid($devices);

        // Leerer Fund bei vorhandenem Cache (12.09.2026, Solarpark nach
        // Modul-Update: "keine Geraete gefunden"): laeuft ApplyChanges() beim
        // Bibliotheks-Reload, bevor die Partnermodule (MeterHub, InverterHub)
        // wieder bereit sind, findet Discover() nichts - und die Kachel stand
        // bis zum naechsten 5-Minuten-Tick leer. Dann den alten Stand
        // behalten und nach 30 s erneut suchen - hoechstens 15 Minuten lang,
        // danach gilt der leere Fund (Geraete wirklich entfernt).
        $cached = json_decode((string) $this->ReadAttributeString('DeviceCache'), true);
        $cacheAge = time() - (int) @$this->ReadAttributeInteger('LastDiscoveryTs');
        // Auch bei einem Teilfund, waehrend ein Partner "ready: false" meldet
        // (sonst fielen z. B. alle MeterHub-Zaehler kurz aus dem Cache).
        $incomplete = $devices === [] || $this->partnerNotReady;
        $this->partnerNotReady = false;
        if ($incomplete && is_array($cached) && $cached !== [] && $cacheAge < 15 * 60) {
            $this->SendDebug('Discover', NRGDASH_Text::t('empty result with a filled cache - old state is kept, new attempt in 30 s'), 0);
            $this->SetTimerInterval('NRGDASH_Refresh', 30 * 1000);
            return $cached;
        }
        $this->SetTimerInterval('NRGDASH_Refresh', 5 * 60 * 1000);

        $diagnostics = $this->discoverDiagnostics();

        $this->WriteAttributeString('DeviceCache', json_encode($devices));
        $this->WriteAttributeString('GroupCandidates', json_encode($this->groupCandidates));
        $this->WriteAttributeString('AbsorbedWallboxes', json_encode($this->absorbedWallboxes));
        $this->WriteAttributeString('DiagnosticsCache', json_encode($diagnostics));
        $this->WriteAttributeInteger('LastDiscoveryTs', time());
        $this->SetStatus(102);
        // Nur bei Aenderung loggen (Forum hbraun, 28.11.2026: der 5-Minuten-Timer
        // schrieb 288 gleiche Zeilen am Tag). Erster Lauf nach Start zaehlt als Aenderung.
        $logKey = count($devices) . '/' . count($diagnostics);
        if ($this->GetBuffer('DiscoveryLogKey') !== $logKey) {
            $this->SetBuffer('DiscoveryLogKey', $logKey);
            $this->LogMessage(
                NRGDASH_Text::t('NRG Dashboard: %d devices, %d diagnostic entries found', count($devices), count($diagnostics)),
                KL_MESSAGE
            );
        }
        // Sichtbare Rueckmeldung im Konfigurationsformular - vorher lief der
        // "Geraete jetzt suchen"-Button komplett ins Leere (nur Log-Eintrag,
        // keine Rueckmeldung im Formular selbst). UpdateFormField ist ein
        // No-Op, wenn kein Formular gerade offen ist.
        $this->UpdateFormField('DiscoveryResult', 'caption', $this->getDiscoverySummaryLine());
        // Auch die Liste "Automatisch gefundene Geräte" neu befuellen - sonst zeigte sie
        // nach dem Suchen noch den alten Stand ("9 Geräte gefunden", aber 7 Zeilen).
        $this->UpdateFormField('DeviceVisibility', 'values', json_encode($this->deviceToggleRows()));

        // Ereignisgesteuert statt gepollt (Muster: InverterHubTile - RegisterMessage
        // je Quellvariable, sofortiger Push bei jeder Aenderung). Der 5-Minuten-
        // Timer laeuft nur noch fuer Discover() selbst (neue/entfernte Geraete
        // erkennen); Werte werden NICHT mehr auf den naechsten Timer-Tick
        // vertroestet. Vorheriger Fehler: UpdateVisualizationValue() lief NUR
        // hier drin, alle 5 Minuten - Dietmar sah dadurch bis zu 5 Minuten alte
        // Werte und hielt es fuer einen Refresh-Bug (war keiner, aber zurecht
        // bemaengelt: InverterHub aktualisiert instantan, wir nicht).
        $this->subscribeToDeviceVariables($devices);
        $this->pushTile(false);

        return $devices;
    }

    /**
     * Registriert VM_UPDATE-Nachrichten auf jede powerID/socID der aktuellen
     * Geraeteliste, damit MessageSink() bei jeder Aenderung sofort einen
     * frischen Payload pusht - keine Wartezeit auf den naechsten Discover()-
     * Timer-Tick. Alte Registrierungen werden zuerst vollstaendig entfernt
     * (Discover() laeuft selten genug, dass ein kompletter Neuaufbau billig
     * ist und keine verwaisten Registrierungen zurueckbleiben, z.B. wenn eine
     * Wallbox entfernt wurde).
     */
    private function subscribeToDeviceVariables(array $devices): void
    {
        foreach ($this->GetMessageList() as $senderID => $messages) {
            foreach ($messages as $msg) {
                if ($msg === VM_UPDATE) {
                    $this->UnregisterMessage($senderID, VM_UPDATE);
                }
            }
        }
        foreach ($devices as $d) {
            foreach (['powerID', 'socID'] as $field) {
                $vid = $d[$field] ?? 0;
                if ($vid > 0 && IPS_VariableExists($vid)) {
                    $this->RegisterMessage($vid, VM_UPDATE);
                }
            }
            foreach (($d['sumPowerIDs'] ?? []) as $sp) {
                $vid = (int) ($sp[0] ?? 0);
                if ($vid > 0 && IPS_VariableExists($vid)) {
                    $this->RegisterMessage($vid, VM_UPDATE);
                }
            }
        }
    }

    public function MessageSink($timestamp, $senderID, $message, $data)
    {
        if ($message === IPS_KERNELMESSAGE && isset($data[0]) && $data[0] === KR_READY) {
            $this->ApplyChanges();
            return;
        }
        if ($message === VM_UPDATE) {
            // Guard gegen "InstanceInterface is not available": VM_UPDATE-
            // Nachrichten fuer beobachtete Geraete-Variablen (subscribeToDeviceVariables())
            // koennen noch zugestellt werden, waehrend der Kernel diese eigene
            // Instanz gerade neu laedt (z.B. Modulverwaltung-Update eines
            // Partnermoduls loest einen Kernel-Zyklus aus) - in diesem Fenster
            // ist $this->buildPayload() (ReadAttribute/GetValue) nicht
            // aufrufbar. Gefunden 31.08.2026 (Systemlog-Fund EMS-Sitzung),
            // wiederholt waehrend eines OCPPHub-Modulupdates in der Nacht.
            if (IPS_GetKernelRunlevel() !== KR_READY || !IPS_InstanceExists($this->InstanceID)) {
                return;
            }
            try {
                $this->pushTile(false);
            } catch (\Throwable $e) {
                // Kein Absturz der Instanz durch ein einzelnes verpasstes
                // Update - der naechste VM_UPDATE oder Discover()-Tick holt
                // den aktuellen Stand ohnehin nach.
            }
        }
    }

    public function GetVisualizationTile()
    {
        $html = NRGDASH_Text::kachelHtml((string) file_get_contents(__DIR__ . '/module.html'), self::TILE_TEXTS);
        $html .= '<script>handleMessage(' . json_encode($this->buildPayload()) . ');</script>';
        return $html;
    }

    /**
     * Fuehrt einen Steuerbefehl an einem Partnermodul (ChargerHub/OCPPHub)
     * ab und faengt sowohl echte Exceptions als auch jede unerwartet
     * ausgegebene Textausgabe (PHP-Warning/Notice, die per try/catch NICHT
     * abgefangen wuerde) auf - beides koennte sonst unsere JSON-Antwort im
     * Hook korrumpieren (Fund 31.08.2026, OCPPHubLadepunkt::RemoteStart()-
     * ArgumentCountError haette ohne diesen Schutz die Antwort verstuemmelt).
     * Rueckgabe: null bei Erfolg, sonst Fehlertext fuer die JSON-Antwort.
     */
    /**
     * Loest zu einer RequestAction-gebundenen Variablen-ID das Paar
     * [InstanzID, Ident] auf, das IPS_RequestAction() tatsaechlich braucht.
     * KORRIGIERT 31.08.2026 (OCPPHub-Befund): IPS_RequestAction() hat KEINE
     * Variablen-ID+Wert-Form - der Kernel-Einstiegspunkt ist immer
     * IPS_RequestAction($InstanceID, $Ident, $Value), siehe der gleiche Fund
     * bei ChargerHub/InverterHub (25.07.2026, EMS::setGoodweMode()-
     * Kommentar). Unser bisheriger 2-Parameter-Aufruf war schlicht falsch.
     */
    private function resolveActionTarget(int $vid): ?array
    {
        $obj = IPS_GetObject($vid);
        $ident = (string) ($obj['ObjectIdent'] ?? '');
        $parentID = (int) ($obj['ParentID'] ?? 0);
        if ($ident === '' || $parentID <= 0) {
            return null;
        }
        // Variablen liegen nicht immer DIREKT unter der Instanz: ChargerHub legt
        // sie in Kategorien (CAT_control/CAT_device) ab, IPS_GetParent() liefert
        // dort die Kategorie - IPS_RequestAction() meldet dann "Instanz #... existiert
        // nicht" (Forum Mstaudi, 06.10.2026). Also zum naechsten Vorfahren mit
        // ObjectType 1 (Instanz) hochlaufen.
        for ($hops = 0; $hops < 8 && $parentID > 0; $hops++) {
            if (!IPS_ObjectExists($parentID)) {
                return null;
            }
            if ((int) (IPS_GetObject($parentID)['ObjectType'] ?? -1) === 1) {
                return [$parentID, $ident];
            }
            $parentID = (int) (IPS_GetObject($parentID)['ParentID'] ?? 0);
        }
        return null;
    }

    private function runPartnerCall(callable $fn): ?string
    {
        ob_start();
        try {
            $fn();
        } catch (\Throwable $e) {
            ob_end_clean();
            return $e->getMessage();
        }
        $stray = ob_get_clean();
        if ($stray !== '') {
            $this->LogMessage(NRGDASH_Text::t('Unexpected output on wallbox control command: %s', substr($stray, 0, 500)), KL_WARNING);
            // Den Text des Partnermoduls mit anzeigen (Forum Mstaudi, 05.10.2026:
            // "Aktion am Partnermodul fehlgeschlagen" ohne erkennbaren Grund) -
            // meist eine PHP-Warnung/Meldung des Partners, ohne HTML und gekuerzt.
            $text = trim(preg_replace('/\s+/', ' ', strip_tags($stray)));
            if ($text !== '') {
                return NRGDASH_Text::t('Unexpected response from the partner module: %s (see the Symcon system log).', mb_substr($text, 0, 240));
            }
            return NRGDASH_Text::t('Unexpected response from the partner module (see the Symcon system log).');
        }
        return null;
    }

    /**
     * Fuer die Fehlersuche (0.17.20): jeden Abruf der eigenstaendigen Seite im Debug vermerken - Seitenaufruf (die ganze Seite wird
     * geladen) getrennt von Datenabruf (?json=1) und Aktion. So sieht man, ob ein Fremdsystem (z. B. IPSView) die Seite regelmaessig
     * komplett neu laedt.
     */
    private function hookDebug(): void
    {
        $art = isset($_GET['json']) ? 'Daten' : (isset($_GET['action']) ? 'Aktion' : 'SEITE');
        $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 90);
        $this->SendDebug('Hook', sprintf('%s seq=%s von %s UA=%s', $art, (string) ($_GET['seq'] ?? '-'), (string) ($_SERVER['REMOTE_ADDR'] ?? '?'), $ua), 0);
    }

    /**
     * Liefert die Kachel als eigenstaendige Webseite (fuer IPSView-WebView/
     * Popup oder jeden Browser). Aufruf: /hook/nrgdashtile<InstanzID>.
     * Mit ?json=1 werden nur die Daten geliefert (fuer die Auto-Aktualisierung).
     * 1:1 Muster Prognoses Energiebilanz::ProcessHookData().
     */
    public function ProcessHookData()
    {
        $this->hookDebug();
        // Geraete-Detailseite (Klick auf einen Knoten der Energiefluss-
        // Kachel): bildschirmfuellende Ansicht mit allen Vertragsfeldern
        // des Geraets + Leistungs-/Energie-Diagrammen. Bewusst ueber den
        // WebHook statt in der Kachel selbst - die Kachel kann im Grid zu
        // klein fuer Diagramme sein (Dietmar, 28.08.2026).
        // Einfuehrungs-Tour bestaetigt (28.08.2026) - vom Tour-Overlay in
        // module.html per fetch() aufgerufen, siehe Create().
        if (isset($_GET['dismissTour'])) {
            $this->WriteAttributeBoolean('TourSeen', true);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true]);
            return;
        }
        // Wallbox-Steuerung von der Detailseite aus (30.08.2026) - die
        // Detailseite laeuft in einem eigenen iframe/Kontext ohne direkten
        // PHP-Rueckkanal, deshalb ueber denselben WebHook wie dismissTour.
        // Zielinstanz kommt IMMER vom Aufrufer mit (detail.html kennt sie
        // aus dem 'control'-Feld ihres eigenen Payloads) - wir vertrauen
        // ihr hier NICHT blind: FindDeviceByKey() muss dieselbe instanceID
        // fuer den mitgesendeten Geraete-Key bestaetigen, sonst koennte
        // jeder beliebige Aufrufer eine fremde Instanz-ID unterschieben.
        if (isset($_GET['wallboxAction'])) {
            header('Content-Type: application/json; charset=utf-8');
            // Demomodus-Verteidigung (01.09.2026) - ChargerControlInfo()
            // liefert im Demomodus zwar kein 'control'-Feld mehr, die
            // Detailseite zeigt also keine Buttons an, aber eine bereits
            // im Browser offene/gecachte Seite koennte den Request trotzdem
            // absetzen. Serverseitig zusaetzlich hart blockieren, damit
            // "keine Auswirkungen auf das System" (Dietmar) auch dann gilt.
            if ($this->readBoolProperty('DemoMode', false)) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => NRGDASH_Text::t('Control is disabled in demo mode.')]);
                return;
            }
            $key = (string) ($_GET['key'] ?? '');
            $d = $this->FindDeviceByKey($key);
            $instanceID = (int) ($d['instanceID'] ?? 0);
            $expected = (int) ($_GET['instanceId'] ?? 0);
            if ($d === null || $instanceID <= 0 || $instanceID !== $expected || ($d['function'] ?? '') !== 'charger' || !empty($d['externallyManaged'])) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => NRGDASH_Text::t('Invalid or non-controllable device.')]);
                return;
            }
            // OCPPHub-eigener Vorfuehrmodus (01.09.2026) - OCPPHub lehnt den
            // Befehl ohnehin an der eigenen Absendestelle ab (unser
            // runPartnerCall() faengt das sauber ab), hier nur fuer eine
            // klare Fehlermeldung statt eines generischen Partnermodul-Fehlers.
            if (($d['transport'] ?? '') === 'ocpp' && function_exists('OHUB_IsDemoMode')) {
                $splitterId = (int) @IPS_GetProperty($instanceID, 'SplitterID');
                if ($splitterId > 0 && @OHUB_IsDemoMode($splitterId)) {
                    http_response_code(403);
                    echo json_encode(['ok' => false, 'error' => NRGDASH_Text::t('Control is disabled in demo mode (OCPPHub).')]);
                    return;
                }
            }
            $action = (string) $_GET['wallboxAction'];
            // Transportneutral, ueber die vom Vertrag gelieferte Variable
            // (chargeEnableID/currentLimitID) - wirkt gleichermassen bei
            // ChargerHub und OCPPHub, ohne dass wir hier deren jeweiliges
            // Praefix kennen muessen. IPS_RequestAction() braucht InstanzID+
            // Ident, nicht die VariablenID - resolveActionTarget() loest das
            // aus dem Variablenobjekt auf (siehe deren Docblock).
            if ($action === 'setEnable') {
                $vid = (int) ($d['chargeEnableID'] ?? 0);
                if ($vid <= 0 || !IPS_VariableExists($vid) || (IPS_GetVariable($vid)['VariableAction'] ?? 0) <= 0) {
                    http_response_code(400);
                    echo json_encode(['ok' => false, 'error' => NRGDASH_Text::t('Charging enable cannot be controlled on this device.')]);
                    return;
                }
                $target = $this->resolveActionTarget($vid);
                if ($target === null) {
                    http_response_code(400);
                    echo json_encode(['ok' => false, 'error' => NRGDASH_Text::t('Charging enable cannot be controlled on this device (no ident determinable).')]);
                    return;
                }
                $err = $this->runPartnerCall(function () use ($target) {
                    IPS_RequestAction($target[0], $target[1], ($_GET['active'] ?? '1') === '1');
                });
            } elseif ($action === 'setCurrent') {
                $vid = (int) ($d['currentLimitID'] ?? 0);
                if ($vid <= 0 || !IPS_VariableExists($vid) || (IPS_GetVariable($vid)['VariableAction'] ?? 0) <= 0) {
                    http_response_code(400);
                    echo json_encode(['ok' => false, 'error' => NRGDASH_Text::t('Current limit cannot be controlled on this device.')]);
                    return;
                }
                $target = $this->resolveActionTarget($vid);
                if ($target === null) {
                    http_response_code(400);
                    echo json_encode(['ok' => false, 'error' => NRGDASH_Text::t('Current limit cannot be controlled on this device (no ident determinable).')]);
                    return;
                }
                $min = (int) ($d['minCurrent'] ?? 6);
                $max = (int) ($d['maxCurrent'] ?? 32);
                $amps = max($min, min($max, (int) ($_GET['amps'] ?? $min)));
                $err = $this->runPartnerCall(function () use ($target, $amps) {
                    IPS_RequestAction($target[0], $target[1], $amps);
                });
            } elseif ($action === 'start' && function_exists('OHUBL_ManualStart')) {
                $err = $this->runPartnerCall(function () use ($instanceID) {
                    OHUBL_ManualStart($instanceID, 0);
                });
            } elseif ($action === 'stop' && function_exists('OHUBL_ManualStop')) {
                $err = $this->runPartnerCall(function () use ($instanceID) {
                    OHUBL_ManualStop($instanceID);
                });
            } elseif ($action === 'override' && function_exists('OHUBL_SetDailyOverride')) {
                $err = $this->runPartnerCall(function () use ($instanceID) {
                    OHUBL_SetDailyOverride($instanceID, ($_GET['active'] ?? '1') === '1');
                });
            } else {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => NRGDASH_Text::t('Unknown or unavailable action.')]);
                return;
            }
            if ($err !== null) {
                http_response_code(500);
                echo json_encode(['ok' => false, 'error' => NRGDASH_Text::t('Action on the partner module failed: %s', $err)]);
                return;
            }
            echo json_encode(['ok' => true]);
            return;
        }
        // Wallbox-Cockpit, Bedienung (25.10.2026): Ladeart/Ladeziel/Frist/Befehl der EMS-Wallbox ueber die EMS-Variablen EMS_WBn_*. Die
        // Wallbox wird SERVERSEITIG aus Seite (key) und Leistungsvariable bestimmt und nur bei eindeutiger Zuordnung bedient; Werte werden
        // geprueft (Auswahllisten, Bereiche), schnelle Wiederholungen je Variable abgewiesen (jede Aenderung laedt die EMS-Instanz neu).
        if (isset($_GET['emsWbAction'])) {
            header('Content-Type: application/json; charset=utf-8');
            $fail = function (int $code, string $msg): void {
                http_response_code($code);
                echo json_encode(['ok' => false, 'error' => $msg]);
            };
            if ($this->readBoolProperty('DemoMode', false)) {
                $fail(403, NRGDASH_Text::t('Control is disabled in demo mode.'));
                return;
            }
            $field = (string) $_GET['emsWbAction'];
            $key = (string) ($_GET['key'] ?? '');
            $pid = (int) ($_GET['powerId'] ?? 0);
            $d = $this->FindDeviceByKey($key);
            if ($d === null || $this->normalizeDeviceCategory((string) ($d['function'] ?? '')) !== 'wallbox'
                || !in_array($pid, array_map('intval', $this->SessionPowerIDs($key, $d, (int) ($d['powerID'] ?? 0))), true)) {
                $fail(403, NRGDASH_Text::t('Invalid wallbox.'));
                return;
            }
            $ec = $this->EmsWallboxControls($pid);
            if ($ec === null || !isset($ec[2][$field])) {
                $fail(400, NRGDASH_Text::t('This wallbox cannot be assigned unambiguously to an EMS wallbox or cannot be operated.'));
                return;
            }
            if (empty($ec[3])) {
                $fail(409, NRGDASH_Text::t('This wallbox is not controlled by the EMS, the settings would have no effect.'));
                return;
            }
            [$emsInst, $n, $vars] = $ec;
            $vid = $vars[$field];
            $raw = (string) ($_GET['value'] ?? '');
            if ($field === 'mode' || $field === 'command') {
                $allowed = array_map(static function ($o) { return (int) $o[0]; }, $this->VariableOptions($vid));
                if ($field === 'command') {
                    $allowed = array_values(array_diff($allowed, [0]));
                }
                $val = (int) $raw;
                if (!ctype_digit(ltrim($raw, '-')) || !in_array($val, $allowed, true)) {
                    $fail(400, NRGDASH_Text::t('Invalid value.'));
                    return;
                }
            } elseif ($field === 'kwh') {
                $pres = @IPS_GetVariablePresentation($vid);
                $val = (float) str_replace(',', '.', $raw);
                if (!is_numeric(str_replace(',', '.', $raw)) || $val < (float) ($pres['MIN'] ?? 0) || $val > (float) ($pres['MAX'] ?? 100)) {
                    $fail(400, NRGDASH_Text::t('Charging target outside the permitted range.'));
                    return;
                }
            } else {
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $raw)) {
                    $fail(400, NRGDASH_Text::t('Please enter the deadline as HH:MM.'));
                    return;
                }
                $val = $raw;
            }
            $bufKey = 'EmsWbLast_' . $vid;
            if (time() - (int) $this->GetBuffer($bufKey) < 5) {
                $fail(429, NRGDASH_Text::t('Please wait a moment – the EMS reloads after every change.'));
                return;
            }
            $this->SetBuffer($bufKey, (string) time());
            $target = $this->resolveActionTarget($vid);
            if ($target === null) {
                $fail(400, NRGDASH_Text::t('Variable cannot be operated (no ident determinable).'));
                return;
            }
            $err = $this->runPartnerCall(function () use ($target, $val) {
                IPS_RequestAction($target[0], $target[1], $val);
            });
            if ($err !== null) {
                $fail(500, NRGDASH_Text::t('Action on the EMS failed: %s', $err));
                return;
            }
            $this->LogMessage(NRGDASH_Text::t('Wallbox operation via the detail page: EMS_WB%d %s = %s', $n, $field, (string) $val), KL_MESSAGE);
            echo json_encode(['ok' => true]);
            return;
        }
        // Wochen-Frist speichern (EMS ab 0.92.0, EMS_SetWeekTargets): Wallbox serverseitig wie bei emsWbAction bestimmt (nur eindeutige Zuordnung), Tage
        // geprueft (1..7, HH:MM oder leer, Ladeziel 0..200), EIN gebuendelter Aufruf (jedes gueltige Set laedt die EMS-Instanz neu), Ratenschutz 5 s.
        if (isset($_GET['emsWeekSave'])) {
            header('Content-Type: application/json; charset=utf-8');
            $fail = function (int $code, string $msg, array $errors = []): void {
                http_response_code($code);
                echo json_encode(['ok' => false, 'error' => $msg, 'errors' => $errors]);
            };
            if ($this->readBoolProperty('DemoMode', false)) {
                $fail(403, NRGDASH_Text::t('Control is disabled in demo mode.'));
                return;
            }
            if (!function_exists('EMS_SetWeekTargets')) {
                $fail(400, NRGDASH_Text::t('The EMS does not offer the weekly deadline.'));
                return;
            }
            $key = (string) ($_GET['key'] ?? '');
            $pid = (int) ($_GET['powerId'] ?? 0);
            $d = $this->FindDeviceByKey($key);
            if ($d === null || $this->normalizeDeviceCategory((string) ($d['function'] ?? '')) !== 'wallbox'
                || !in_array($pid, array_map('intval', $this->SessionPowerIDs($key, $d, (int) ($d['powerID'] ?? 0))), true)) {
                $fail(403, NRGDASH_Text::t('Invalid wallbox.'));
                return;
            }
            $ec = $this->EmsWallboxControls($pid);
            if ($ec === null) {
                $fail(400, NRGDASH_Text::t('This wallbox cannot be assigned unambiguously to an EMS wallbox.'));
                return;
            }
            $emsInst = (int) $ec[0];
            if (empty($ec[3])) {
                $fail(409, NRGDASH_Text::t('This wallbox is not controlled by the EMS, the settings would have no effect.'));
                return;
            }
            $n = (int) $ec[1];
            $in = json_decode((string) ($_GET['days'] ?? ''), true);
            if (!is_array($in) || count($in) < 1 || count($in) > 7) {
                $fail(400, NRGDASH_Text::t('Invalid days.'));
                return;
            }
            $days = [];
            foreach ($in as $row) {
                $day = (int) ($row['day'] ?? 0);
                $time = (string) ($row['time'] ?? '');
                $kwh = (float) ($row['kwh'] ?? 0);
                if ($day < 1 || $day > 7 || ($time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) || $kwh < 0 || $kwh > 200) {
                    $fail(400, NRGDASH_Text::t('Invalid deadline or invalid charging target.'));
                    return;
                }
                $days[] = ['day' => $day, 'time' => $time, 'kwh' => round($kwh, 1)];
            }
            $bufKey = 'EmsWeekLast_' . $n;
            if (time() - (int) $this->GetBuffer($bufKey) < 5) {
                $fail(429, NRGDASH_Text::t('Please wait a moment – the EMS reloads after every change.'));
                return;
            }
            $this->SetBuffer($bufKey, (string) time());
            $payload = ['days' => $days];
            $rev = (string) ($_GET['revision'] ?? '');
            if ($rev !== '') {
                $payload['revision'] = $rev;
            }
            $res = null;
            $err = $this->runPartnerCall(function () use ($emsInst, $n, $payload, &$res) {
                $res = EMS_SetWeekTargets($emsInst, $n, json_encode($payload));
            });
            if (is_string($res)) {
                $res = json_decode($res, true);
            }
            if ($err !== null) {
                $fail(500, NRGDASH_Text::t('Action on the EMS failed: %s', $err));
                return;
            }
            if (!is_array($res) || empty($res['ok'])) {
                $fail(422, NRGDASH_Text::t('Not saved.'), is_array($res['errors'] ?? null) ? $res['errors'] : []);
                return;
            }
            $this->LogMessage(NRGDASH_Text::t('Weekly deadline saved via the detail page: EMS wallbox %d (%d days)', $n, count($days)), KL_MESSAGE);
            echo json_encode(['ok' => true]);
            return;
        }
        // Steuerhoheit einer ChargerHub-Wallbox umstellen (25.10.2026): nur ueber die oeffentlichen ChargerHub-Funktionen (kein IPS_SetProperty
        // auf fremden Instanzen), Wert gegen CHUB_GetManagedByOptions geprueft, Ratenschutz, Vorfuehrmodus gesperrt, im Systemprotokoll.
        if (isset($_GET['wbManagedBy'])) {
            header('Content-Type: application/json; charset=utf-8');
            $fail = function (int $code, string $msg): void {
                http_response_code($code);
                echo json_encode(['ok' => false, 'error' => $msg]);
            };
            if ($this->readBoolProperty('DemoMode', false)) {
                $fail(403, NRGDASH_Text::t('Control is disabled in demo mode.'));
                return;
            }
            if (!function_exists('CHUB_GetManagedByOptions') || !function_exists('CHUB_SetManagedBy')) {
                $fail(400, NRGDASH_Text::t('This ChargerHub version does not offer the switchover.'));
                return;
            }
            $key = (string) ($_GET['key'] ?? '');
            $pid = (int) ($_GET['powerId'] ?? 0);
            $d = $this->FindDeviceByKey($key);
            if ($d === null || $this->normalizeDeviceCategory((string) ($d['function'] ?? '')) !== 'wallbox'
                || !in_array($pid, array_map('intval', $this->SessionPowerIDs($key, $d, (int) ($d['powerID'] ?? 0))), true)) {
                $fail(403, NRGDASH_Text::t('Invalid wallbox.'));
                return;
            }
            $abs = json_decode((string) $this->ReadAttributeString('AbsorbedWallboxes'), true);
            $iid = 0;
            foreach (array_merge($this->GetDevices(), is_array($abs) ? $abs : []) as $c) {
                if ((int) ($c['powerID'] ?? 0) === $pid && ($c['source'] ?? '') === 'chargerhub' && (int) ($c['instanceID'] ?? 0) > 0) {
                    $iid = (int) $c['instanceID'];
                    break;
                }
            }
            $value = (string) ($_GET['value'] ?? '');
            $allowed = [];
            if ($iid > 0) {
                try {
                    foreach ((array) @CHUB_GetManagedByOptions($iid) as $o) {
                        if (is_array($o) && isset($o['value'])) {
                            $allowed[] = (string) $o['value'];
                        }
                    }
                } catch (\Throwable $e) {
                }
            }
            if ($iid <= 0 || !in_array($value, $allowed, true)) {
                $fail(400, NRGDASH_Text::t('Invalid value or not a ChargerHub wallbox.'));
                return;
            }
            $bufKey = 'ManagedByLast_' . $iid;
            if (time() - (int) $this->GetBuffer($bufKey) < 5) {
                $fail(429, NRGDASH_Text::t('Please wait a moment.'));
                return;
            }
            $this->SetBuffer($bufKey, (string) time());
            $res = null;
            $err = $this->runPartnerCall(function () use ($iid, $value, &$res) {
                $res = CHUB_SetManagedBy($iid, $value);
            });
            if ($err === null && is_array($res) && empty($res['ok'])) {
                $err = (string) ($res['error'] ?? NRGDASH_Text::t('rejected'));
            }
            if ($err !== null) {
                $fail(500, NRGDASH_Text::t('Switchover failed: %s', $err));
                return;
            }
            $this->LogMessage(NRGDASH_Text::t('Wallbox control authority switched via the detail page: ChargerHub #%d -> %s', $iid, $value), KL_MESSAGE);
            echo json_encode(['ok' => true]);
            return;
        }
        // Aufschachteln (03.09.2026): Mitglieder eines Sammelknotens fuer die
        // naechste Ebene - Schluessel ist ein Top-Level-Geraet ODER selbst
        // schon ein Mitglied (<Key>'>'<Index>...), beliebig tief.
        // Schaltgruppen (MeterHub-Vertrag 1.4, 03.09.2026): switchID ist eine
        // ganz normale, per EnableAction() RequestAction-gebundene Bool-
        // Variable - derselbe transportneutrale Weg wie chargeEnableID
        // (resolveActionTarget() liest Parent-Instanz+Ident direkt aus dem
        // Variablenobjekt, kein Partnermodul-Wissen noetig). Funktioniert
        // identisch fuer Top-Level-Geraete UND Mitglieder jeder Tiefe, weil
        // beide ueber FindDeviceByKey()/'switchID' aufgeloest werden.
        if (isset($_GET['switchAction'])) {
            header('Content-Type: application/json; charset=utf-8');
            if ($this->readBoolProperty('DemoMode', false)) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => NRGDASH_Text::t('Control is disabled in demo mode.')]);
                return;
            }
            $key = (string) ($_GET['key'] ?? '');
            $d = $this->FindDeviceByKey($key);
            $vid = (int) ($d['switchID'] ?? 0);
            if ($d === null || $vid <= 0 || !IPS_VariableExists($vid) || (IPS_GetVariable($vid)['VariableAction'] ?? 0) <= 0) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => NRGDASH_Text::t('Invalid or non-switchable device.')]);
                return;
            }
            $target = $this->resolveActionTarget($vid);
            if ($target === null) {
                http_response_code(500);
                echo json_encode(['ok' => false, 'error' => NRGDASH_Text::t('Target instance could not be determined.')]);
                return;
            }
            $value = ($_GET['value'] ?? '1') === '1';
            $err = $this->runPartnerCall(function () use ($target, $value) {
                IPS_RequestAction($target[0], $target[1], $value);
            });
            if ($err !== null) {
                http_response_code(500);
                echo json_encode(['ok' => false, 'error' => NRGDASH_Text::t('Switching failed: %s', $err)]);
                return;
            }
            echo json_encode(['ok' => true]);
            return;
        }
        if (isset($_GET['members'])) {
            header('Content-Type: application/json; charset=utf-8');
            $key = (string) $_GET['members'];
            $parent = $this->FindDeviceByKey($key);
            echo json_encode([
                'ok'      => $parent !== null,
                'key'     => $key,
                'label'   => (string) ($parent['label'] ?? ''),
                'value'   => $parent !== null ? $this->resolvePowerValue($parent) : null,
                'members' => $this->MembersForKey($key),
            ]);
            return;
        }
        if (isset($_GET['detail'])) {
            $key = (string) $_GET['detail'];
            $day = isset($_GET['day']) ? (string) $_GET['day'] : '';
            if (isset($_GET['json'])) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($this->BuildDetailPayload($key, $day));
                return;
            }
            header('Content-Type: text/html; charset=utf-8');
            $html = NRGDASH_Text::kachelHtml((string) file_get_contents(__DIR__ . '/detail.html'), self::DETAIL_TEXTS);
            echo str_replace('/*%%PAYLOAD%%*/', 'handleDetail(' . json_encode($this->BuildDetailPayload($key, $day)) . ');', $html);
            return;
        }
        // Nachforderung der eigenstaendigen Webseite (IPSView/Browser): dort gibt es
        // kein requestAction() des Symcon-Rahmens (Fund somm bei PVMonitor,
        // 20.09.2026, gleiche Ursache hier fuer den neuen Quoten-Knopf). Nur der
        // lesende Quoten-Abruf - keine schreibenden Aktionen ueber den offenen Hook.
        if (isset($_GET['action'])) {
            header('Content-Type: application/json; charset=utf-8');
            if ((string) $_GET['action'] !== 'quotasLoad') {
                echo json_encode([]);
                return;
            }
            $this->hookCapture = [];
            $this->RequestAction('quotasLoad', (string) ($_GET['value'] ?? '{}'));
            $out = $this->hookCapture;
            $this->hookCapture = null;
            echo '[' . implode(',', $out) . ']';
            return;
        }
        if (isset($_GET['json'])) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($this->buildPayload());
            return;
        }
        header('Content-Type: text/html; charset=utf-8');
        $html = NRGDASH_Text::kachelHtml((string) file_get_contents(__DIR__ . '/module.html'), self::TILE_TEXTS);
        $html .= '<script>function requestAction(ident,value){fetch(window.location.pathname+"?action="+encodeURIComponent(ident)'
               . '+"&value="+encodeURIComponent(value||"{}")).then(function(r){return r.json();})'
               . '.then(function(l){l.forEach(function(m){handleMessage(m);});}).catch(function(){});}</script>';
        $html .= '<script>handleMessage(' . json_encode($this->buildPayload()) . ');'
               . 'setInterval(function(){fetch(window.location.pathname+"?json=1")'
               . '.then(function(r){return r.text();}).then(function(t){handleMessage(t);})'
               . '.catch(function(){});},30000);</script>';
        echo $html;
    }

    /**
     * Baut die Nutzlast fuer die Kachel (Phase 2: Energiefluss-Diagramm).
     * Ergaenzt jedes Geraet um seinen aktuellen Leistungswert (aufgeloest
     * aus powerID) - der Discovery-Cache selbst speichert nur die Referenz,
     * damit ein Cache-Alter die Werte nie veralten laesst (Discover() laeuft
     * nur alle 5 Minuten, Werte werden bei jedem Rendern/UpdateVisualizationValue
     * frisch gelesen).
     */
    /**
     * Kurzer Zwischenspeicher fuer teure Partnermodul-/Preis-Abfragen im Paketaufbau (0.17.21): Ergebnis fuer $ttl Sekunden im
     * Instanz-Buffer. Gemessen auf Privat: ohne ihn kostete der Aufbau ~1,2 s je Paket, davon ~0,8 s Preiskurve, ~0,2 s Fahrzeuge.
     */
    private function memo(string $key, int $ttl, callable $fn)
    {
        $c = json_decode((string) $this->GetBuffer('memo_' . $key), true);
        if (is_array($c) && isset($c['t']) && (time() - (int) $c['t']) < $ttl) {
            return $c['v'];
        }
        $v = $fn();
        $this->SetBuffer('memo_' . $key, (string) json_encode(['t' => time(), 'v' => $v]));
        return $v;
    }

    private float $lapT = 0.0;
    private function lap(string $name): void
    {
        $n = microtime(true);
        if ($name !== 'start') {
            $this->pushStat('lap_' . $name, (int) round(($n - $this->lapT) * 1000));
        }
        $this->lapT = $n;
    }

    private function buildPayload(): array
    {
        $this->lap('start');
        // Key VOR jeder Umbenennung berechnen (deviceKey() nutzt das Label -
        // wird der Anzeigename unten ueberschrieben, muss der Abgleich mit der
        // gespeicherten Einstellung trotzdem auf der URSPRUENGLICHEN,
        // discovery-stabilen Bezeichnung beruhen, sonst geht der Bezug beim
        // naechsten Rendern sofort wieder verloren).
        $overrides = $this->deviceOverrideMap();
        $devices = array_map(function (array $d) use ($overrides) {
            $key = $this->deviceKey($d);
            // Lesende Migration alter Schluessel (siehe overrideFor()) - eine
            // vor 0.9.16 gespeicherte Ausblendung greift damit sofort, ohne
            // dass das Formular erst neu gespeichert werden muss.
            $o = $this->overrideFor($d, $overrides);
            $d['_visible'] = $o['enabled'] ?? true;
            // Stabiler Schluessel fuer die Klick-Detailansicht (Knoten ->
            // /hook/...?detail=<key>) - bewusst der discovery-stabile
            // deviceKey() VOR jeder Umbenennung, damit der Link auch nach
            // einer Nutzer-Umbenennung dasselbe Geraet trifft.
            $d['detailKey'] = $key;
            // Nutzer-Bezeichnung (Formular "Automatisch gefundene Geräte",
            // Spalte "Bezeichnung") - leer = Vorgabe der Quelle behalten.
            if (!empty($o['name'])) {
                $d['label'] = $o['name'];
            }
            $d['value'] = $this->resolvePowerValue($d);
            // Veraltete Messung (13.09.2026, ChargerHub/OCPPHub Vertrag 1.3,
            // generisch fuer jede Quelle mit lastSeenAt): liegt die letzte
            // echte Messung laenger als STALE_AFTER_SEC zurueck, ist der
            // Variablenwert (z. B. eingefrorene 0 W) keine Aussage mehr -
            // Knoten zeigt "keine aktuelle Messung" statt einer Leistung.
            $lastSeen = (int) ($d['lastSeenAt'] ?? 0);
            if ($lastSeen > 0 && time() - $lastSeen > self::STALE_AFTER_SEC) {
                $d['stale'] = true;
                $d['value'] = 0.0;
                $d['sub'] = NRGDASH_Text::t('no current measurement');
            }
            // Manueller Invert-Schalter (Netz/Batterie) - nur bei manuell
            // konfigurierten Geraeten gesetzt (discoverManualCore()).
            // Manuelles Netz: Vorzeichen steckt bereits in powerSign (resolvePowerValue).
            $invertLive = !empty($d['invert']) && !(($d['function'] ?? '') === 'grid' && ($d['source'] ?? '') === 'manual');
            if ($invertLive && $d['value'] !== null) {
                $d['value'] = -$d['value'];
            }
            if (!empty($d['socID'])) {
                $d['soc'] = $this->resolveVariableValue((int) $d['socID']);
            }
            // Schaltgruppen (MeterHub-Vertrag 1.4, 03.09.2026) - switchID/
            // switchStateID sind *ID-Referenzen, hier auf fertige Werte
            // aufgeloest (Muster: socID -> soc direkt darueber).
            $switchVid = (int) ($d['switchID'] ?? 0);
            if ($switchVid > 0 && IPS_VariableExists($switchVid)) {
                $d['switchable'] = true;
                $d['switchOn'] = (bool) GetValueBoolean($switchVid);
            }
            $switchStateVid = (int) ($d['switchStateID'] ?? 0);
            if ($switchStateVid > 0 && IPS_VariableExists($switchStateVid)) {
                $d['switchState'] = (int) GetValue($switchStateVid);
            }
            // Wallbox-Sonderfall (InverterHub, 27.07.2026): "eingesteckt aber
            // nicht ladend" (0 W) gilt trotzdem als aktiv/volle Farbe, nicht
            // ausgegraut. plugStateID kommt entweder unveraendert aus
            // CHUB_GetFunctions durch (normalizeEntry() entfernt keine Felder)
            // oder aus der manuellen Verbraucherliste samt plugOp/plugVal.
            if (!empty($d['plugStateID'])) {
                $d['plugged'] = $this->resolvePluggedCondition($d);
            }
            // Gestern-Vergleich als Geisterring (28.08.2026) - nur bei
            // tatsaechlich vorhandener powerID und Archivwert, sonst bleibt
            // das Feld weg und der Ring entfaellt in der Darstellung.
            if (!empty($d['powerID'])) {
                $yv = $this->GetYesterdayValue((int) $d['powerID']);
                if ($yv !== null) {
                    // Vorzeichen der eigenen Variable (MeterHub-Netz: + = Bezug),
                    // powerScale wie in resolvePowerValue() (siehe dort).
                    $d['yesterdayValue'] = $yv * (int) ($d['powerSign'] ?? 1) * (float) ($d['powerScale'] ?? 1.0);
                }
            }
            return $d;
        }, $this->GetDevices());

        $this->lap('devices');
        // Strompreis-Trend-Sparkline am Netz-Knoten (28.08.2026, Dietmar:
        // "alles direkt umsetzen") - nutzt dieselbe Preisquelle wie die
        // Detailseite (Tibber, sonst BDEW-Naeherung) - PriceSlotsForDay()
        // liest nur bereits vorliegende/gecachte Werte, keine eigene
        // Netzabfrage, daher ohne zusaetzlichen Throttle bei jedem
        // buildPayload()-Aufruf vertretbar.
        // Eine Auswahlstelle fuer den Netzknoten (11.09.2026, siehe
        // primaryGridDevice()) - vorher "erster grid-Eintrag", was bei zwei
        // Netzzaehlern den Preis an den verzoegerten Abrechnungszaehler hing.
        $gridIdx = $this->primaryGridDevice($devices);
        // Einspeiseverguetung fuer die Erloes-Anzeige (12.09.2026) - an den
        // primaeren Netzknoten, unabhaengig davon, ob Preis-Slots vorliegen.
        $feedInCt = $this->FeedInTariffCt();
        if ($gridIdx !== null && $feedInCt > 0) {
            $devices[$gridIdx]['feedInTariff'] = $feedInCt;
        }
        if ($gridIdx !== null) {
            $dayStart = strtotime('today');
            $dayEnd = strtotime('+1 day', $dayStart);
            $slots = $this->memo('priceDay' . $dayStart, 120, fn () => $this->PriceSlotsForDay($dayStart, $dayEnd));
            if (count($slots) > 0) {
                $trend = [];
                foreach ($slots as $s) {
                    $trend[] = ['t' => (int) ($s['start'] ?? 0), 'price' => (float) ($s['price'] ?? 0)];
                }
                $devices[$gridIdx]['priceTrend'] = $trend;
                $devices[$gridIdx]['priceNow'] = $this->PriceAt($slots, time());
            }
        }

        $this->lap('price');
        // PV-Prognose-Fortschrittsring am Solar-Knoten (28.08.2026).
        $pvIdx = null;
        foreach ($devices as $i => $dd) {
            if (($dd['function'] ?? '') === 'pv') {
                $pvIdx = $i;
                break;
            }
        }
        if ($pvIdx !== null) {
            $pvPowerID = (int) (!empty($devices[$pvIdx]['usingFallback'])
                ? ($devices[$pvIdx]['fallbackPowerID'] ?? 0)
                : ($devices[$pvIdx]['powerID'] ?? 0));
            $ring = $this->PvForecastRing($pvPowerID);
            if ($ring !== null) {
                $devices[$pvIdx]['forecastRatio'] = $ring['ratio'];
            }
        }

        $this->lap('pvring');
        // Peak-Marker auf der Speiche - je Geraet mit powerID, throttled.
        foreach ($devices as $i => $dd) {
            $usingFb = !empty($dd['usingFallback']);
            $pid = (int) ($usingFb ? ($dd['fallbackPowerID'] ?? 0) : ($dd['powerID'] ?? 0));
            if ($pid > 0) {
                $peak = $this->GetPeakTodayW($pid);
                if ($peak !== null) {
                    // powerScale wie in resolvePowerValue() (siehe dort).
                    $pScale = (float) ($usingFb ? ($dd['fallbackPowerScale'] ?? 1.0) : ($dd['powerScale'] ?? 1.0));
                    $devices[$i]['peakTodayW'] = $peak * $pScale;
                }
            }
        }

        $this->lap('peak');
        // Autarkiegrad-Ringsegment am Haus-Knoten entfernt (Dietmar, 23.09.2026) -
        // durch den Quoten-Knopf (EnergyQuotas()/DayQuotasCached()) ersetzt.

        // Fahrzeug-Zuordnung fuer Wallboxen (Dietmar, 29.07.2026: bei
        // eingestecktem Auto sollen subText/SOC-Ring das ERKANNTE Fahrzeug
        // zeigen, nicht nur "Wallbox aktiv") - muss VOR dem Ausblenden/
        // Reindizieren unten laufen, AssignVehicles() liefert Indizes auf
        // dieses $devices-Array.
        $vehicles = $this->memo('vehicles', 20, fn () => $this->AllVehicles());
        if (count($vehicles) > 0) {
            $assign = $this->AssignVehicles($devices, $vehicles);
            foreach ($assign as $wbIdx => $a) {
                $v = $vehicles[$a['v']];
                $devices[$wbIdx]['socHave'] = true;
                $devices[$wbIdx]['soc'] = round((float) GetValue($v['socID']));
                $devices[$wbIdx]['sub'] = $v['name'];
                // Nur bei automatisch erkannten Tessie-Fahrzeugen vorhanden
                // (manuelle Fahrzeug-Zeilen kennen keine Reichweite) - fuer die
                // "Für mich"-Kennzahl auf der Wallbox-Detailseite.
                if (!empty($v['rangeKm'])) {
                    $devices[$wbIdx]['vehicleRangeKm'] = $v['rangeKm'];
                }
                $this->PublishVehicleNameToChargerHub($devices[$wbIdx], $v['name'], $a['correlated']);
            }
        }

        // Grid-Rewards-Hinweis am Wallbox-Knoten (Dietmar, 08.11.2026)
        $gridRewards = $this->memo('gridRewards', 20, fn () => $this->GridRewardWallboxes($devices));
        if (count($gridRewards) > 0) {
            foreach ($devices as $i => $dd) {
                $gpid = (int) (!empty($dd['usingFallback']) ? ($dd['fallbackPowerID'] ?? 0) : ($dd['powerID'] ?? 0));
                if ($gpid > 0 && isset($gridRewards[$gpid])) {
                    $devices[$i]['gridReward'] = $gridRewards[$gpid];
                }
            }
        }

        // Diagnose-Warnstufe direkt am betroffenen Knoten sichtbar machen
        // (Dietmar, 28.08.2026: "Diagnose-Warnungen direkt am Knoten" -
        // bisher nur im separaten Diagnose-Badge unten rechts, dort leicht
        // zu uebersehen). Alle aktuell existierenden Diagnose-Eintraege
        // (yield_vs_forecast/mppt_string_compare/riso) beziehen sich auf
        // die PV-Anlage - deshalb hier bewusst pauschal auf 'pv'-Geraete
        // angewendet statt an eine einzelne powerID zu binden, die es in
        // keinem der drei Eintragstypen einheitlich gibt. Schlechteste
        // Stufe gewinnt (kritisch > auffaellig > null).
        $this->lap('vehicles+gridrewards');
        $diagnostics = $this->resolveDiagnostics();
        $worstLevel = null;
        foreach ($diagnostics as $diag) {
            $lvl = $diag['level'] ?? null;
            if ($lvl === 'kritisch') {
                $worstLevel = 'kritisch';
                break;
            }
            if ($lvl === 'auffaellig' && $worstLevel === null) {
                $worstLevel = 'auffaellig';
            }
        }
        if ($worstLevel !== null) {
            foreach ($devices as &$dRef) {
                if (($dRef['function'] ?? '') === 'pv') {
                    $dRef['warnLevel'] = $worstLevel;
                }
            }
            unset($dRef);
        }

        $this->lap('diag');
        // Vom Nutzer ausgeblendete Geraete entfernen (siehe "Automatisch
        // gefundene Geräte"-Liste im Formular) - erst hier bei der Anzeige,
        // NICHT schon beim Discover()/Cache: ein ausgeblendetes Geraet soll
        // beim naechsten Formular-Oeffnen weiterhin in der Liste auftauchen,
        // nur eben abgewaehlt, nicht spurlos verschwinden.
        $devices = array_values(array_filter($devices, function (array $d) {
            return $d['_visible'];
        }));

        $this->lap('filter');
        return [
            'ok'          => true,
            'devices'     => $devices,
            // Zeitpunkt des letzten erfolgreichen Discover()-Laufs (Struktur:
            // neue/entfernte Geraete) - NICHT der Wert-Aktualisierung, die
            // laeuft ereignisgesteuert und viel haeufiger (MessageSink()).
            'updatedAt'   => (int) $this->ReadAttributeInteger('LastDiscoveryTs'),
            // Zeitpunkt DIESES Payload-Aufbaus - Dietmar (27.07.2026): weicht
            // die Statuszeile von InverterHubTiles statischem "Verbunden" ab
            // und zeigt einen Zeitstempel, muss der auch sekundengenau die
            // tatsaechliche (ereignisgesteuerte) Aktualisierung wiedergeben,
            // nicht nur den seltenen Discover()-Takt.
            'renderedAt'  => time(),
            // Darstellungs-Einstellungen (1:1 InverterHubTile-Feldnamen,
            // module.html liest dieselben Schluessel).
            'bg'          => $this->ColorOrEmpty($this->readIntProperty('ColorBackground', self::DEF_BACKGROUND)),
            'font'        => $this->FontStack($this->readStringProperty('FontFamily', self::DEF_FONT)),
            'transMs'     => $this->TransitionValue(),
            'flowRefW'    => $this->FlowRefValue(),
            // "Hinter dem Doppelpfeil" (28.08.2026) - echte Instanz-
            // Variablen statt Formular-Property/localStorage, siehe Create().
            'hideInactive' => (bool) $this->GetValue('HideInactive'),
            'coupleBolt'   => (bool) $this->GetValue('CoupleBoltPower'),
            'coupleGlow'   => (bool) $this->GetValue('CoupleGlowPower'),
            'effectIntensity' => (int) $this->GetValue('EffectIntensity'),
            // Ebenenwechsel-Animationen (10.09.2026) - 0-2 = feste Wahl,
            // 3 = "Zufällig" (module.html wuerfelt dann selbst je Ereignis).
            'openAnimStyle'    => (int) $this->GetValue('OpenAnimStyle'),
            // Saison-Effekte (Halloween): 0 automatisch nach Datum, 1 aus, 2 immer; Ton separat
            'seasonal'         => (int) $this->GetValue('Seasonal'),
            'seasonalSound'    => (int) $this->GetValue('SeasonalSound'),
            'seasonalBg'       => (int) $this->GetValue('SeasonalBg'),
            'blockedAnimStyle' => (int) $this->GetValue('BlockedAnimStyle'),
            // Pfad des eigenen WebHooks - die Kachel oeffnet darueber bei
            // Klick auf einen Geraete-Knoten die bildschirmfuellende
            // Detailseite (?detail=<key>) in einem neuen Browser-Tab.
            'hookPath'    => '/hook/nrgdashtile' . $this->InstanceID,
            'diagnostics' => $diagnostics,
            // Netzampel-Farbwaesche im Hintergrund (28.08.2026) - null, wenn
            // keine StromGedacht-Instanz vorhanden/aktiviert ist.
            'gridAmpel'   => $this->GridAmpel(),
            // Einfuehrungs-Tour bei erster Benutzung (28.08.2026).
            'showTour'    => !(bool) $this->ReadAttributeBoolean('TourSeen'),
            // Aktuelle EMS-Schaltentscheidung inkl. Begruendung (03.09.2026,
            // Dietmar: "was und warum das EMS schaltet") - Vertrag
            // EMS_GetCurrentDecision(), rein lesend. null, wenn kein EMS
            // installiert/aktiv oder der Vertrag (noch) fehlt.
            'emsDecision' => $this->ReadEmsDecision(),
            // Automatische Vorfuehrung (03.09.2026) - nur Vorstellungs-Instanzen.
            'autoTour'    => (bool) $this->GetValue('DemoAutoTour'),
            // Quoten-Knopf (23.09.2026): Tageswert steckt im Haupt-Payload (fuer die
            // Ringe im Knopf selbst, throttled), Monat/Jahr/Gesamt laedt der Knopf
            // per requestAction('quotasLoad') nach (siehe RequestAction()).
            'dayQuotas'   => $this->DayQuotasCached(),
            // Knoten-Anordnung per Drag & Drop (23.09.2026) - Array von
            // item.key-Werten in Wunsch-Reihenfolge, siehe RegisterAttribute
            // in Create(). Leeres Array = automatische Anordnung wie bisher.
            'nodeOrder'   => json_decode($this->ReadAttributeString('NodeOrder'), true) ?: [],
        ];
    }

    /**
     * Liest EMS_GetCurrentDecision() (Verbund-Vertrag, contractVersion "1.0")
     * - mode/reason/source/since. function_exists()-Waechter (Kernprinzip:
     * kein Modul setzt ein anderes voraus), zusaetzlich try/catch gegen
     * einen Fehler auf EMS-Seite. Type-neutral: reicht das Feld einfach
     * durch, keine eigene Interpretation von source/modeCode.
     */
    private function ReadEmsDecision(): ?array
    {
        if (!function_exists('EMS_GetCurrentDecision')) {
            return null;
        }
        $ids = @IPS_GetInstanceListByModuleID(NRGDASH_GUID_EMS);
        if (!is_array($ids) || count($ids) !== 1) {
            return null;
        }
        try {
            $raw = @EMS_GetCurrentDecision((int) $ids[0]);
        } catch (Throwable $e) {
            return null;
        }
        $state = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($state) || !isset($state['mode'], $state['reason'])) {
            return null;
        }
        return [
            'active' => (bool) ($state['active'] ?? true),
            'mode'   => (string) $state['mode'],
            'reason' => (string) $state['reason'],
            'source' => (string) ($state['source'] ?? ''),
            'since'  => (int) ($state['since'] ?? 0),
        ];
    }

    /**
     * Loest die in GetDiagnostics() gecachten Referenzen (measuredPowerID/
     * measuredID/stringPowerIDs) auf aktuelle Live-Werte auf - bewusst LIVE
     * gelesen statt geglaettet, exakt wie InverterHubMonitor selbst
     * (Rueckmeldung 27.07.2026: Riso/MPPT-Werte sind bei ihnen ungeglaettet,
     * ein einzelner Ausreisser darf durchschlagen). level/threshold/reason
     * kommen bereits fertig bewertet vom Anbieter - hier wird NICHTS davon
     * neu berechnet, nur der/die Anzeige-Wert(e) ergaenzt. Type-neutral:
     * kennt keinen der `type`-Werte, sondern nur, dass Feldnamen auf
     * ID/IDs enden (Muster: fruehere renderDiagnostics()-Fassung).
     */
    private function resolveDiagnostics(): array
    {
        $entries = $this->GetDiagnostics();
        return array_map(function (array $e) {
            if (isset($e['measuredPowerID'])) {
                $e['measured'] = $this->resolveVariableValue((int) $e['measuredPowerID']);
            }
            if (isset($e['measuredID'])) {
                $e['measuredValue'] = $this->resolveVariableValue((int) $e['measuredID']);
            }
            if (isset($e['stringPowerIDs']) && is_array($e['stringPowerIDs'])) {
                $vals = [];
                foreach ($e['stringPowerIDs'] as $n => $vid) {
                    $vals[$n] = $this->resolveVariableValue((int) $vid);
                }
                $e['stringValues'] = $vals;
            }
            return $e;
        }, $entries);
    }

    /**
     * ReadPropertyInteger()/ReadPropertyString() liefern `false` statt des
     * Standardwerts, wenn die Property (noch) nicht registriert ist - real
     * aufgetreten am 27.07.2026: ein reiner Datei-Pull + ApplyChanges() auf
     * eine BEREITS existierende Instanz reicht nicht, um neu in Create()
     * hinzugefuegte RegisterPropertyX-Aufrufe zu registrieren (das passiert
     * nur bei einem echten Modul-Reload ueber die Modulverwaltung). Ohne
     * diese Absicherung fuehrte das zu einem Fatal Error (TypeError: false
     * an einen int-Parameter). Diese Helfer machen das Fehlen einer
     * Property robust, statt sich auf einen rechtzeitigen Modul-Reload zu
     * verlassen.
     */
    private function readIntProperty(string $name, int $default): int
    {
        // @ unterdrueckt gezielt NUR die "Eigenschaft ... nicht gefunden"-Warnung
        // dieses einen Aufrufs (fehlende Property auf einer Instanz, die vor der
        // Formular-Erweiterung angelegt wurde - siehe Kommentar oben). Der
        // Rueckgabewert wird trotzdem korrekt geprueft; kein anderer Fehler
        // dieser Zeile wird verschluckt. Ohne das flutet jedes VM_UPDATE-
        // Ereignis (mehrmals pro Minute) das Systemprotokoll mit vier
        // identischen Warnzeilen.
        $v = @$this->ReadPropertyInteger($name);
        return is_int($v) ? $v : $default;
    }

    private function readStringProperty(string $name, string $default): string
    {
        $v = @$this->ReadPropertyString($name);
        return is_string($v) ? $v : $default;
    }

    private function readBoolProperty(string $name, bool $default = false): bool
    {
        $v = @$this->ReadPropertyBoolean($name);
        return is_bool($v) ? $v : $default;
    }

    /**
     * Einspeiseverguetung in ct/kWh (12.09.2026): primaer aus dem
     * Szenariorechner (Wirtschaftlichkeitsrechner), damit die Verguetung nur
     * an EINER Stelle gepflegt wird - genau eine Instanz, Wert > 0. Sonst
     * (kein oder mehrere Rechner) das eigene Formularfeld als Ersatz.
     * Der Szenariorechner hat dafuer (noch) keinen Vertrag, daher die
     * Property direkt; Instanzstatus egal, die Konfiguration gilt trotzdem.
     */
    private function FeedInTariffCt(): float
    {
        // Seit 13.09.2026 aus EMS_GetPlantInfo() (Vertrag 'plantinfo' 1.0):
        // EMS loest die Verguetung verbundweit an einer Stelle auf
        // (eingetragen > Variable > aus Inbetriebnahme + kWp berechnet).
        // Ein reiner Platzhalter zaehlt nicht - dann lieber keine Erloes-
        // Anzeige bzw. das eigene Feld. Ohne EMS: eigenes Formularfeld.
        if (function_exists('EMS_GetPlantInfo')) {
            $ems = $this->pickSingleActiveInstance(@IPS_GetInstanceListByModuleID(NRGDASH_GUID_EMS));
            if ($ems > 0) {
                $info = @EMS_GetPlantInfo($ems);
                if (is_string($info)) {
                    $info = json_decode($info, true);
                }
                $ct = is_array($info) ? (float) ($info['verguetungCt'] ?? 0) : 0.0;
                if ($ct > 0 && ($info['verguetungQuelle'] ?? '') !== 'platzhalter') {
                    return $ct;
                }
            }
        }
        return $this->readFloatProperty('FeedInTariffCt', 0.0);
    }

    private function readFloatProperty(string $name, float $default): float
    {
        $v = @$this->ReadPropertyFloat($name);
        return (is_float($v) || is_int($v)) ? (float) $v : $default;
    }

    private function ColorOrEmpty(int $color): string
    {
        return $color < 0 ? '' : sprintf('#%06x', $color);
    }

    private function FontStack(string $family): string
    {
        if ($family === 'system' || $family === '') {
            return '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
        }
        return $family;
    }

    private function FlowRefValue(): int
    {
        // Seit 10.09.2026 echte Variable statt Property (siehe $doppelpfeil
        // in Create()) - GetValue() statt readIntProperty(), gleiches
        // Muster wie HideInactive/CoupleBoltPower/CoupleGlowPower.
        $v = (int) $this->GetValue('FlowRefW');
        return ($v >= 500 && $v <= self::MAX_FLOWREF) ? $v : self::DEF_FLOWREF;
    }

    private function TransitionValue(): int
    {
        $v = (int) $this->GetValue('TransitionMs');
        return ($v >= 0 && $v <= 5000) ? $v : self::DEF_TRANSITION;
    }

    /**
     * Liest den aktuellen Leistungswert eines Geraete-Eintrags aus seiner
     * powerID (Referenz, kein gecachter Wert - siehe *_GetFunctions-
     * Konvention). null, wenn keine powerID vorhanden oder die Variable
     * zwischenzeitlich geloescht wurde (genau der Fall, den dieses Modul
     * gegenueber IPS View robust machen soll).
     */
    // Schwelle, ab der ein Primaerwert als "haengengeblieben" statt nur
    // ruhig gilt und auf den Fallback umgeschaltet wird (Dietmar, 30.07.2026:
    // "fuer eine Steuerung sehr sehr wichtig" - ein eingefrorener statt ein
    // fehlender Wert ist fuer einen Regler das gefaehrlichere Szenario).
    // Deutlich groesszuegiger als MeterHubs 5s-Polling, damit normale
    // Netzwerk-/Poll-Jitter keinen Fehlalarm ausloest.
    private const FALLBACK_STALE_SECONDS = 60;

    /**
     * Liest den Leistungswert, mit Rueckfall auf eine zweite (redundante)
     * Quelle, falls die primaere fehlt ODER seit FALLBACK_STALE_SECONDS
     * nicht mehr aktualisiert wurde. $device wird per Referenz uebergeben,
     * damit 'measured'/'usingFallback' beim tatsaechlichen Umschalten
     * mitgesetzt werden koennen - nutzt damit dieselbe bestehende
     * 'measured'-Kennzeichnung (≈-Anzeige), die HeishaMons eigene grobe
     * Schaetzung bereits kennzeichnet, statt eine neue UI extra zu bauen.
     */
    private function resolvePowerValue(array &$device): ?float
    {
        $id = (int) ($device['powerID'] ?? 0);
        // Gruppenknoten ohne eigene Messung (0.16.0): Summe der Mitglieder, je [powerID, Skalierung, Vorzeichen]
        if ($id <= 0 && !empty($device['sumPowerIDs']) && is_array($device['sumPowerIDs'])) {
            $sum = 0.0;
            $any = false;
            foreach ($device['sumPowerIDs'] as [$sid, $sscale, $ssign]) {
                $sv = $this->resolveVariableValue((int) $sid);
                if ($sv !== null) {
                    $sum += $sv * (float) $sscale * (int) $ssign;
                    $any = true;
                }
            }
            return $any ? $sum : null;
        }
        $value = $id > 0 ? $this->resolveVariableValue($id) : null;
        // powerScale (26.09.2026, Forum-Fund somm, siehe discoverManual-
        // Consumers()) - nur bei frei gewaehlten "Weitere Verbraucher"-
        // Variablen gesetzt, deren Einheit Kilowatt statt Watt ist. Alle
        // Hub-Vertraege liefern bereits Watt, Vorgabe 1.0 aendert dort nichts.
        $scale = (float) ($device['powerScale'] ?? 1.0);

        $fallbackId = (int) ($device['fallbackPowerID'] ?? 0);
        if ($fallbackId > 0 && $this->isStaleOrMissing($id, $value)) {
            $fbValue = $this->resolveVariableValue($fallbackId);
            if ($fbValue !== null) {
                $device['measured'] = $device['fallbackMeasured'] ?? true;
                $device['usingFallback'] = true;
                $fbScale = (float) ($device['fallbackPowerScale'] ?? 1.0);
                return $fbValue * $fbScale * $this->activePowerSign($device);
            }
        }
        return $value === null ? null : $value * $scale * $this->activePowerSign($device);
    }

    /**
     * Vorzeichen der GERADE gelesenen Quelle (siehe normalizeEntry(),
     * 'powerSign'): primaer oder - bei usingFallback - die Ersatzquelle mit
     * ihrem eigenen Vorzeichen. Fuer jede Stelle, die Werte oder Archiv-
     * Zeitreihen der Leistungsvariable vorzeichenabhaengig auswertet.
     */
    private function activePowerSign(array $device): int
    {
        return !empty($device['usingFallback'])
            ? (int) ($device['fallbackPowerSign'] ?? 1)
            : (int) ($device['powerSign'] ?? 1);
    }

    /**
     * Variable + Vorzeichen fuer ARCHIV-Auswertungen (0.17.10, Forum Sirkentucky):
     * 'usingFallback' ist ein LIVE-Zustand (Hauptwert seit >60 s nicht aktualisiert) und
     * gehoert nicht in Archivrechnungen - sonst rechnet die Tabelle, je nach Moment des
     * Oeffnens, ueber die Ersatzvariable (bei ihm nur Nullen, anderes Vorzeichen).
     * Reihenfolge: Hauptvariable, wenn archiviert; sonst Ersatzvariable, wenn archiviert;
     * sonst die Live-Wahl wie bisher. @return array{0:int,1:int} [Variable, Vorzeichen]
     */
    private function archivePowerSource(array $device): array
    {
        $arch = $this->ArchiveID();
        $main = (int) ($device['powerID'] ?? 0);
        $fb = (int) ($device['fallbackPowerID'] ?? 0);
        if ($arch > 0) {
            if ($main > 0 && @AC_GetLoggingStatus($arch, $main)) {
                return [$main, (int) ($device['powerSign'] ?? 1)];
            }
            if ($fb > 0 && @AC_GetLoggingStatus($arch, $fb)) {
                return [$fb, (int) ($device['fallbackPowerSign'] ?? 1)];
            }
        }
        $live = !empty($device['usingFallback']) ? $fb : $main;
        return [$live, $this->activePowerSign($device)];
    }

    // Throttle fuer die Gestern-Vergleichsabfrage - buildPayload() laeuft
    // ereignisgesteuert und viel haeufiger als der Wert sich sinnvoll
    // aendern kann; eine Archivabfrage je Geraet und Aufruf waere unnoetige
    // Last auf dem Archiv-Modul.
    private const YESTERDAY_CACHE_TTL_SEC = 300;

    /**
     * Wert derselben Variable von "gestern zur gleichen Uhrzeit", fuer den
     * Geisterring am Knoten (Dietmar, 28.08.2026). Kalendertag-Differenz
     * bewusst ueber strtotime('-1 day', ...) statt $now-86400 (DST-Regel,
     * siehe CLAUDE.md) - an den zwei Umstellungstagen waere "vor 24h" sonst
     * nicht "gestern zur gleichen Uhrzeit".
     */
    private function GetYesterdayValue(int $id): ?float
    {
        if ($id <= 0 || !IPS_VariableExists($id) || !function_exists('AC_GetLoggedValues')) {
            return null;
        }
        $now = time();
        $cache = json_decode((string) $this->ReadAttributeString('YesterdayCache'), true);
        if (!is_array($cache)) {
            $cache = [];
        }
        $entry = $cache[(string) $id] ?? null;
        if (is_array($entry) && ($now - ($entry['fetchedAt'] ?? 0)) < self::YESTERDAY_CACHE_TTL_SEC) {
            return $entry['value'] ?? null;
        }

        $arch = $this->ArchiveID();
        if ($arch <= 0) {
            return null;
        }
        $target = strtotime('-1 day', $now);
        $rows = @AC_GetLoggedValues($arch, $id, $target - 900, $target + 900, 0);
        $value = null;
        if (is_array($rows) && count($rows) > 0) {
            $best = null;
            $bestDiff = PHP_INT_MAX;
            foreach ($rows as $row) {
                $diff = abs(($row['TimeStamp'] ?? 0) - $target);
                if ($diff < $bestDiff) {
                    $bestDiff = $diff;
                    $best = $row;
                }
            }
            if ($best !== null) {
                $value = (float) ($best['Avg'] ?? $best['Value'] ?? 0);
            }
        }

        $cache[(string) $id] = ['value' => $value, 'fetchedAt' => $now];
        $this->WriteAttributeString('YesterdayCache', json_encode($cache));
        return $value;
    }

    private const PV_FORECAST_CACHE_TTL_SEC = 300;

    /**
     * PV-Prognose-Fortschrittsring (28.08.2026): Tagesertrag bisher (aus dem
     * Archiv integriert, DaySeries()) im Verhaeltnis zur Tagesprognose
     * (Statusvariable "Today" der Prognose-Instanz - bewusst NICHT
     * PVF_GetForecast(), das koennte einen Wetter-API-Abruf ausloesen,
     * siehe InverterHub/CLAUDE.md "PVF_GetForecast NICHT pollen"). Throttled
     * wie GetYesterdayValue().
     */
    private function PvForecastRing(int $pvPowerID): ?array
    {
        if ($pvPowerID <= 0) {
            return null;
        }
        $now = time();
        $cache = json_decode((string) $this->ReadAttributeString('PvForecastCache'), true);
        if (!is_array($cache)) {
            $cache = [];
        }
        if (is_array($cache) && ($now - ($cache['fetchedAt'] ?? 0)) < self::PV_FORECAST_CACHE_TTL_SEC) {
            return $cache['ratio'] !== null ? $cache : null;
        }

        $result = ['ratio' => null, 'todayKWh' => null, 'forecastKWh' => null, 'fetchedAt' => $now];
        $pvfId = $this->PvfInstanceID();
        if ($pvfId > 0) {
            $forecastVid = $this->FindVarByIdent($pvfId, 'Today');
            $forecastKWh = $forecastVid > 0 ? (float) GetValue($forecastVid) : 0.0;
            if ($forecastKWh > 0) {
                $dayStart = strtotime('today');
                $series = $this->DaySeries($pvPowerID, $dayStart, $now);
                if (count($series) >= 2) {
                    $intervalHours = ((float) ($series[1][0] - $series[0][0])) / 3600000;
                    $todayKWh = 0.0;
                    foreach ($series as [, $w]) {
                        $todayKWh += max(0.0, $w) * $intervalHours / 1000;
                    }
                    $result['ratio'] = max(0.0, min(1.2, $todayKWh / $forecastKWh));
                    $result['todayKWh'] = $todayKWh;
                    $result['forecastKWh'] = $forecastKWh;
                }
            }
        }
        $this->WriteAttributeString('PvForecastCache', json_encode($result));
        return $result['ratio'] !== null ? $result : null;
    }

    private const PEAK_CACHE_TTL_SEC = 300;

    /** Tagesspitze (Betrag, W) fuer den Peak-Marker auf der Speiche - throttled
     *  wie GetYesterdayValue(), gleiche DaySeries()-Quelle wie der PV-Prognose-Ring. */
    private function GetPeakTodayW(int $id): ?float
    {
        if ($id <= 0) {
            return null;
        }
        $now = time();
        $cache = json_decode((string) $this->ReadAttributeString('PeakTodayCache'), true);
        if (!is_array($cache)) {
            $cache = [];
        }
        $entry = $cache[(string) $id] ?? null;
        if (is_array($entry) && ($now - ($entry['fetchedAt'] ?? 0)) < self::PEAK_CACHE_TTL_SEC) {
            return $entry['value'] ?? null;
        }
        $series = $this->DaySeries($id, strtotime('today'), $now);
        $peak = null;
        foreach ($series as [, $w]) {
            $abs = abs($w);
            if ($peak === null || $abs > $peak) {
                $peak = $abs;
            }
        }
        $cache[(string) $id] = ['value' => $peak, 'fetchedAt' => $now];
        $this->WriteAttributeString('PeakTodayCache', json_encode($cache));
        return $peak;
    }

    private function SgwInstanceID(): int
    {
        $ids = @IPS_GetInstanceListByModuleID(NRGDASH_GUID_STROMGEDACHT);
        return $this->pickSingleActiveInstance($ids);
    }

    private const SG_COLORS = [-1 => '#00bfa5', 1 => '#00c853', 2 => '#ffd600', 3 => '#ff6d00', 4 => '#d50000'];

    /** Netzampel-Farbwaesche im Hintergrund (28.08.2026) - liest nur die
     *  bereits vom StromGedacht-Timer aktualisierte Statusvariable, keine
     *  eigene Netzabfrage, daher ungedrosselt vertretbar. */
    private function GridAmpel(): ?array
    {
        if (!function_exists('SGW_GetState')) {
            return null;
        }
        $id = $this->SgwInstanceID();
        if ($id <= 0) {
            return null;
        }
        $state = @SGW_GetState($id);
        if (!is_array($state) || $state['state'] === null) {
            return null;
        }
        $s = (int) $state['state'];
        return ['state' => $s, 'color' => self::SG_COLORS[$s] ?? null, 'label' => $state['label'] ?? ''];
    }

    private const AUTARKY_CACHE_TTL_SEC = 300;

    /** EnergyQuotas('day'), throttled - siehe DayQuotasCache-Kommentar bei Create(). */
    private function DayQuotasCached(): array
    {
        $now = time();
        $cache = json_decode((string) $this->ReadAttributeString('DayQuotasCache'), true);
        if (is_array($cache) && ($now - ($cache['fetchedAt'] ?? 0)) < self::AUTARKY_CACHE_TTL_SEC && isset($cache['data'])) {
            return $cache['data'];
        }
        $data = $this->EnergyQuotas('day');
        $this->WriteAttributeString('DayQuotasCache', json_encode(['data' => $data, 'fetchedAt' => $now]));
        return $data;
    }

    // AutarkyRatioToday() (nur "heute", Ring am Haus-Knoten) entfernt
    // (Dietmar, 23.09.2026) - abgeloest durch EnergyQuotas()/DayQuotasCached()
    // (Tag/Monat/Jahr/Gesamt, Quoten-Knopf).

    private function isStaleOrMissing(int $id, ?float $value): bool
    {
        if ($value === null) {
            return true;
        }
        if ($id <= 0 || !IPS_VariableExists($id)) {
            return true;
        }
        $updated = IPS_GetVariable($id)['VariableUpdated'] ?? 0;
        return (time() - $updated) > self::FALLBACK_STALE_SECONDS;
    }

    // Toleranz fuer den Live-Korrelationstest zweier vermeintlich
    // redundanter Leistungsquellen - grosszuegig genug fuer normale
    // Messabweichung zwischen zwei unabhaengigen Sensoren (Kalibrierung,
    // Zeitpunkt der Ablesung), eng genug um zwei tatsaechlich
    // UNTERSCHIEDLICHE Verbraucher sicher zu unterscheiden (bei ~200W+
    // typischer Waermepumpen-Last wuerde ein zweiter, andersartiger
    // Verbraucher i.d.R. um ein Vielfaches abweichen, nicht nur um Prozente).
    private const SAME_LOAD_TOLERANCE = 0.25;
    private const SAME_LOAD_MIN_SCALE = 50.0;

    // Zusaetzliche ABSOLUTE Toleranz fuer Werte nahe Null (Dietmar,
    // 30.07.2026, live an Netzleistung nahe dem Einspeise-/Bezugs-
    // Nulldurchgang beobachtet): InverterHub=24W, PAC2200=-9.93W - Betrag
    // der Differenz nur ~14W, aber die relative Toleranz griff wegen der
    // 50W-Mindestskala trotzdem nicht (14/50=28% > 25%). Ein rein
    // prozentualer Vergleich versagt strukturell nahe Null, wo bereits
    // kleine absolute Messabweichungen/Zeitversatz zwischen zwei Sensoren
    // relativ riesig wirken. Absolute Toleranz greift ZUSAETZLICH
    // (oder-verknuepft) - reicht die Differenz in Watt aus, gilt die Last
    // unabhaengig vom Prozentwert als identisch.
    private const SAME_LOAD_ABS_TOLERANCE_W = 30.0;

    /**
     * Echter Live-Wertevergleich, BEVOR zwei gleich kategorisierte Quellen
     * (z.B. HeishaMon + MeterHub, beide function='heatpump') als redundant
     * gemergt werden - reine Kategorie-Uebereinstimmung ist kein Beweis
     * (siehe SUITE.md "keine eigene Anlage als Norm annehmen": ein anderer
     * Haushalt kann zwei tatsaechlich getrennte Waermepumpen haben). Ohne
     * aktuell ablesbare Werte auf BEIDEN Seiten wird bewusst NICHT gemergt
     * (im Zweifel lieber zwei sichtbare Verbraucher als einen faelschlich
     * unterschlagenen).
     *
     * Vergleich auf BETRAG, nicht auf Vorzeichen (Dietmar, 30.07.2026):
     * zwei unabhaengige Quellen fuer dieselbe physische Last koennen
     * gegensaetzliche Vorzeichen-Konventionen haben (z.B. eine zaehlt
     * Bezug positiv, die andere negativ) - das macht sie nicht zu einer
     * anderen Last. Frueher wurde abs() nur fuer die Skala verwendet,
     * die eigentliche Differenz aber auf den vorzeichenbehafteten Werten
     * gebildet - dadurch waeren zwei tatsaechlich identische Lasten mit
     * gegenlaeufigem Vorzeichen faelschlich als "verschieden" erkannt
     * worden (Differenz ~2x Betrag statt ~0).
     */
    private function isSameLoad(int $idA, int $idB): bool
    {
        $a = $this->resolveVariableValue($idA);
        $b = $this->resolveVariableValue($idB);
        if ($a === null || $b === null) {
            return false;
        }
        $a = abs($a);
        $b = abs($b);
        $diff = abs($a - $b);
        if ($diff <= self::SAME_LOAD_ABS_TOLERANCE_W) {
            return true;
        }
        $scale = max($a, $b, self::SAME_LOAD_MIN_SCALE);
        return ($diff / $scale) < self::SAME_LOAD_TOLERANCE;
    }

    /**
     * Kategorien, in denen der reale Referenzpunkt typischerweise EIN
     * physischer Punkt je Haushalt ist (Netzanschluss, Hausverbrauch,
     * Batterie, eine bestimmte Waermepumpe) - ein zweiter Eintrag
     * derselben Kategorie ist dort mit hoher Wahrscheinlichkeit eine
     * redundante Zweitmessung, kein zweites echtes Geraet. BEWUSST
     * AUSGESCHLOSSEN: 'wallbox'/'vehicle'/generische 'consumer'-Eintraege -
     * dort sind mehrere Instanzen (WB1/WB2, mehrere Fahrzeuge, mehrere
     * Haushaltsgeraete) der Normalfall, ein automatischer Wertevergleich
     * koennte dort zwei echte, unterschiedliche Geraete faelschlich
     * zusammenlegen (z.B. zwei Waschmaschinen mit zufaellig aehnlicher
     * Momentanleistung).
     */
    private const REDUNDANCY_ELIGIBLE_FUNCTIONS = ['heatpump', 'grid', 'house', 'battery'];

    /**
     * Reichhaltigkeits-Punktzahl einer Quelle fuer die Auswahl als PRIMAER
     * bei einer Anzeige-/Steuerungskachel - NICHT dasselbe wie Abrechnungs-
     * Genauigkeit. Korrektur (Dietmar, 30.07.2026): der erste Wurf hat
     * 'authority'==='billing' stark belohnt (Inexogy ist Dietmars
     * Abrechnungszaehler) und damit live die falsche Quelle als primaer
     * gewaehlt - Inexogy liefert laut Dietmar "absolut am wenigsten Daten"
     * und ist "fuer Steuerungen total ungeeignet" (15-Minuten-Werte, siehe
     * MeterHub-Vertrag 'latency'==='delayed').
     *
     * 'authority' und 'latency' sind laut dem MeterHub-Vertrag (InverterHub/
     * CLAUDE.md, "Abrechnungsgenauer Netzzaehler") ausdruecklich ZWEI
     * ORTHOGONALE Achsen: 'authority' beantwortet "steht der Wert auf der
     * Rechnung?", 'latency' beantwortet "darf ein Echtzeit-Regler darauf
     * regeln?". Fuer DIESE Kachel (Live-Anzeige + potenzielle Steuer-
     * grundlage) zaehlt ausschliesslich Letzteres - 'authority' fliesst
     * hier bewusst NICHT mehr ein. Ein eigener Abrechnungs-/Kostenvergleich
     * waere ein anderer Anwendungsfall (EMS/Kostenauswertung), nicht diese
     * Verbraucherkachel.
     *
     * InverterHub-eigene Eintraege haben kein 'latency'-Feld (der Vertrag
     * sieht es dort nicht vor), gelten aber als eigener, direkter Modbus-
     * Register-Wert ohne Cloud-/Polling-Zwischenschicht implizit als
     * echtzeitfaehig - deshalb der Spezialfall unten statt einer stillen
     * Abwertung mangels Feld.
     */
    private function sourceRichnessScore(array $d): int
    {
        $score = 0;
        if (!empty($d['energyImportID'])) {
            $score += 2;
        }
        if (!empty($d['energyExportID'])) {
            $score += 2;
        }
        $latency = $d['latency'] ?? (($d['source'] ?? '') === 'inverterhub' ? 'realtime' : '');
        if ($latency === 'realtime') {
            $score += 6;
        } elseif ($latency === 'delayed') {
            $score -= 4;
        }
        if (($d['measured'] ?? true) === true) {
            $score += 1;
        }
        return $score;
    }

    /**
     * Generische Redundanz-Erkennung ueber ALLE Quellen (Dietmar,
     * 30.07.2026: "es werden alle Zähler im Auge behalten, nicht nur
     * beim ersten Scan" UND "verallgemeinere das") - laeuft bei JEDEM
     * Discover()-Lauf (5-Minuten-Timer) neu ueber den kompletten,
     * gerade frisch eingelesenen Geraetebestand, nicht nur einmalig beim
     * urspruenglichen HeishaMon/MeterHub-Waermepumpenfall.
     *
     * ZWEISTUFIG, wegen eines live beobachteten Problems (Dietmars drei
     * Netzzaehler Inexogy/PAC2200/InverterHub-eigen): ein reiner
     * Momentan-Wertevergleich (isSameLoad()) ist bei einer schnell
     * schwankenden Groesse wie Netzleistung UND einer Quelle mit
     * 'latency'==='delayed' (Inexogy, bis zu 15 Minuten alter Stand)
     * strukturell instabil - zwei aufeinanderfolgende Discover()-Laeufe
     * clusterten live unterschiedliche Zaehler-Paare, weil Inexogys
     * gecachter Wert mal zufaellig zum aktuellen Live-Wert passte und
     * mal nicht. Ein Vergleich gegen einen bekannt veralteten Wert ist
     * kein verlaesslicher Redundanz-Beweis.
     *
     * Stufe 1: NUR echtzeitfaehige Quellen (latency==='realtime' oder
     * InverterHub-eigene Eintraege ohne latency-Feld, siehe
     * sourceRichnessScore()) werden untereinander per Live-Wert
     * geclustert - hier ist ein Momentanvergleich sinnvoll, weil beide
     * Seiten tatsaechlich einen aktuellen Wert liefern.
     * Stufe 2: Verzoegerte Quellen (z.B. Inexogy) werden NICHT mehr zum
     * Aufbau eines Clusters herangezogen, sondern nur noch NACHTRAEGLICH
     * an einen bereits stufe-1-bestaetigten Cluster derselben Kategorie
     * angehaengt - und auch nur, wenn dieser Cluster noch KEINEN
     * Fallback aus Stufe 1 hat (eine echtzeitfaehige Zweitquelle ist
     * immer die bessere Wahl als eine strukturell veraltete).
     *
     * Je Cluster bleibt nur die reichhaltigste Quelle als PRIMAER
     * sichtbar, die zweitreichhaltigste wird als Fallback angehaengt
     * (resolvePowerValue()), alle weiteren werden nicht mehr separat
     * gezeigt (mehr als ein Fallback-Slot ist im Schema nicht vorgesehen).
     */
    private function mergeRedundantSources(array $devices): array
    {
        $devices = array_values($devices);
        $n = count($devices);

        $isRealtimeCandidate = function (array $d): bool {
            $latency = $d['latency'] ?? (($d['source'] ?? '') === 'inverterhub' ? 'realtime' : '');
            return $latency === 'realtime';
        };

        // Stufe 1: nur echtzeitfaehige Quellen per Live-Wert clustern.
        $clusterOf = array_fill(0, $n, -1);
        $clusters = [];
        for ($i = 0; $i < $n; $i++) {
            $fi = $devices[$i]['function'] ?? '';
            $pidI = (int) ($devices[$i]['powerID'] ?? 0);
            // Sammelzaehler (Summe aus A und B) sind nie "dieselbe Messung" wie
            // ein einzelner Zaehler (Dietmar, 11.09.2026: "Heizung / Klima"
            // #30896 wurde nachts als Fallback unter "Waermepumpe" gefaltet -
            // 1 W vs 10 W liegt unter der 30-W-Absoluttoleranz). Seit 0.9.23
            // laeuft attachMembers() vorher, hasMembers ist hier bekannt.
            if (!empty($devices[$i]['hasMembers']) || !in_array($fi, self::REDUNDANCY_ELIGIBLE_FUNCTIONS, true) || $pidI <= 0 || !$isRealtimeCandidate($devices[$i])) {
                continue;
            }
            for ($j = $i + 1; $j < $n; $j++) {
                $fj = $devices[$j]['function'] ?? '';
                $pidJ = (int) ($devices[$j]['powerID'] ?? 0);
                if ($fj !== $fi || $pidJ <= 0 || !empty($devices[$j]['hasMembers']) || !$isRealtimeCandidate($devices[$j])) {
                    continue;
                }
                if (!$this->isSameLoad($pidI, $pidJ)) {
                    continue;
                }
                $ci = $clusterOf[$i];
                $cj = $clusterOf[$j];
                if ($ci === -1 && $cj === -1) {
                    $clusters[] = [$i, $j];
                    $newIdx = count($clusters) - 1;
                    $clusterOf[$i] = $newIdx;
                    $clusterOf[$j] = $newIdx;
                } elseif ($ci !== -1 && $cj === -1) {
                    $clusters[$ci][] = $j;
                    $clusterOf[$j] = $ci;
                } elseif ($ci === -1 && $cj !== -1) {
                    $clusters[$cj][] = $i;
                    $clusterOf[$i] = $cj;
                } elseif ($ci !== $cj) {
                    foreach ($clusters[$cj] as $idx) {
                        $clusterOf[$idx] = $ci;
                        $clusters[$ci][] = $idx;
                    }
                    $clusters[$cj] = [];
                }
            }
        }

        // Einzelknoten-Cluster fuer jede redundanzfaehige, echtzeitfaehige
        // Quelle anlegen, die in Stufe 1 keinen Treffer hatte - sonst
        // haette Stufe 2 nichts zum Andocken (Cluster entstehen in Stufe 1
        // nur bei einem tatsaechlichen Treffer, nie einzeln).
        for ($i = 0; $i < $n; $i++) {
            if ($clusterOf[$i] !== -1) {
                continue;
            }
            $fi = $devices[$i]['function'] ?? '';
            $pidI = (int) ($devices[$i]['powerID'] ?? 0);
            if (empty($devices[$i]['hasMembers']) && in_array($fi, self::REDUNDANCY_ELIGIBLE_FUNCTIONS, true) && $pidI > 0 && $isRealtimeCandidate($devices[$i])) {
                $clusters[] = [$i];
                $clusterOf[$i] = count($clusters) - 1;
            }
        }

        // Stufe 2: verzoegerte Quellen NUR nachtraeglich an einen bereits
        // bestehenden Stufe-1-Cluster derselben Kategorie anhaengen -
        // NIE als eigenstaendiger Cluster-Beweis, NIE wenn der Cluster
        // schon eine echtzeitfaehige Zweitquelle (Fallback-Kandidat) hat.
        for ($i = 0; $i < $n; $i++) {
            if ($clusterOf[$i] !== -1) {
                continue;
            }
            $fi = $devices[$i]['function'] ?? '';
            if (!empty($devices[$i]['hasMembers']) || !empty($devices[$i]['estimated']) || !in_array($fi, self::REDUNDANCY_ELIGIBLE_FUNCTIONS, true) || $isRealtimeCandidate($devices[$i])) {
                continue;
            }
            foreach ($clusters as $ci => $members) {
                if (count($members) === 0 || count($members) >= 2) {
                    continue; // schon voll (Primaer+Fallback) oder leer
                }
                $memberFn = $devices[$members[0]]['function'] ?? '';
                if ($memberFn === $fi) {
                    $clusters[$ci][] = $i;
                    $clusterOf[$i] = $ci;
                    break;
                }
            }
        }

        $dropIndexes = [];
        foreach ($clusters as $members) {
            $members = array_values(array_unique($members));
            if (count($members) < 2) {
                continue;
            }
            usort($members, function ($a, $b) use ($devices) {
                return $this->sourceRichnessScore($devices[$b]) <=> $this->sourceRichnessScore($devices[$a]);
            });
            $primaryIdx = $members[0];
            $fallback = $devices[$members[1]];
            $devices[$primaryIdx]['fallbackPowerID']       = (int) ($fallback['powerID'] ?? 0);
            $devices[$primaryIdx]['fallbackEnergyImportID'] = (int) ($fallback['energyImportID'] ?? 0);
            $devices[$primaryIdx]['fallbackMeasured']       = (bool) ($fallback['measured'] ?? true);
            $devices[$primaryIdx]['fallbackLabel']          = (string) ($fallback['label'] ?? ($fallback['source'] ?? 'Fallback'));
            $devices[$primaryIdx]['fallbackPowerSign']      = (int) ($fallback['powerSign'] ?? 1);
            foreach ($members as $k => $idx) {
                if ($k > 0) {
                    $dropIndexes[] = $idx;
                }
            }
        }

        foreach ($dropIndexes as $idx) {
            unset($devices[$idx]);
        }
        return array_values($devices);
    }

    private function resolveVariableValue(int $id): ?float
    {
        if ($id > 0 && IPS_VariableExists($id)) {
            return (float) GetValue($id);
        }
        return null;
    }

    /**
     * Wertet die "eingesteckt"-Bedingung einer Wallbox aus (Muster:
     * InverterHubTile "Verbunden-Variable" + Bedingung + Vergleichswert).
     * Nur die beiden in unserer form.json angebotenen Bedingungen: 'truthy'
     * (ist gesetzt: wahr/≠0/nicht leer) und 'ne' (ungleich Vergleichswert -
     * z.B. go-e-Kabeltyp 0="kein Kabel"). ChargerHub-Eintraege haben kein
     * plugOp (kommen direkt aus CHUB_GetFunctions als reiner Bool-Wert) -
     * dafuer bleibt 'truthy' der Rückfall.
     */
    private function resolvePluggedCondition(array $d): bool
    {
        $id = (int) ($d['plugStateID'] ?? 0);
        if ($id <= 0 || !IPS_VariableExists($id)) {
            return false;
        }
        // Denselben Rohwert-Vergleich (plus Profil-Assoziations-Rückweg) wie
        // CondMet()/ValEqualsVar() nutzen (27.09.2026, Forum-Fund
        // sirkentucky) - der vorherige direkte (string)-Vergleich hier hatte
        // dieselbe Schwaeche: bei einer Integer-Variable mit Profil-
        // Assoziationen (z.B. 0/1/2 mit Anzeigetext "Getrennt"/"Verbunden"/
        // "Lädt") sieht der Nutzer nur den Anzeigetext und traegt genau den
        // ein - ein Vergleich gegen den rohen Zahlenwert schlug dann immer
        // fehl.
        $op = (string) ($d['plugOp'] ?? 'truthy');
        $val = (string) ($d['plugVal'] ?? '');
        if ($op === 'ne') {
            return !$this->CondMet($id, 'eq', $val);
        }
        if ($op === 'eq') {
            return (bool) $this->CondMet($id, 'eq', $val);
        }
        return $this->ValTruthy(GetValue($id));
    }

    /**
     * Frei editierbare Fahrzeugliste (Muster: InverterHubTile Vehicles-
     * Property, 1:1 uebernommen). Nur noch als Rueckfall fuer Fahrzeuge OHNE
     * Tessie (anderes Fabrikat) gedacht - siehe AllVehicles(). Zeilen ohne
     * gueltige SOC-Variable werden verworfen - ohne SOC gibt es nichts
     * anzuzeigen, das Fahrzeug waere fuer die Zuordnung nutzlos.
     */
    private function ReadVehicleRows(): array
    {
        $rows = json_decode($this->readStringProperty('Vehicles', '[]'), true);
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $socID = (int) ($row['SocID'] ?? 0);
            if ($socID <= 0 || !IPS_VariableExists($socID)) {
                continue;
            }
            $name = trim((string) ($row['Name'] ?? ''));
            $out[] = [
                'name' => ($name !== '' ? $name : NRGDASH_Text::t('Vehicle')),
                'socID' => $socID,
                'plugID' => (int) ($row['PlugID'] ?? 0),
                'plugOp' => (string) ($row['PlugOp'] ?? 'truthy'),
                'plugVal' => (string) ($row['PlugVal'] ?? ''),
            ];
        }
        return $out;
    }

    /**
     * Tessie-Fahrzeuge VOLLAUTOMATISCH ueber den oeffentlichen Verbund-
     * Vertrag TESSIE_GetVehicleState($id) erkannt - kein manueller Eintrag
     * noetig (Dietmar, 29.07.2026: "wenn alles mit unseren Modulen
     * eingerichtet wurde, dann sollten sich alle Geraetschaften erkennen").
     * 'connected' kommt bereits fertig berechnet aus dem Vertrag (Tessies
     * eigene, robuste Logik: "Ladestatus (Detail)" != 'disconnected', mit
     * Rueckfall auf den Lade-Status - NICHT hier neu nachgebaut). Fuer die
     * Zeitkorrelation in AssignVehicles() zusaetzlich der Ident
     * 'stat_tel_DetailedChargeState' (stabiler Ident, Verbund-Konvention
     * "Idents sind API") fuer den Aenderungszeitpunkt.
     */
    private function discoverTessieVehicles(): array
    {
        $out = [];
        if (!function_exists('TESSIE_GetVehicleState')) {
            return $out;
        }
        foreach (@IPS_GetInstanceListByModuleID(NRGDASH_GUID_TESSIE) as $id) {
            // Deaktivierte Instanzen zaehlen nicht (22.10.2026: zwei doppelte "Schneeflocke"/"Kohlekasten"-Instanzen standen beide auf
            // "verbunden" und machten die Fahrzeug-Zuordnung mehrdeutig; ein deaktivierte Instanz liefert trotzdem noch einen Zustand).
            if ((int) (@IPS_GetInstance((int) $id)['InstanceStatus'] ?? 102) === 104 || !empty(@IPS_GetObject((int) $id)['ObjectIsDisabled'])) {
                continue;
            }
            $raw = @TESSIE_GetVehicleState((int) $id);
            $state = is_string($raw) ? json_decode($raw, true) : $raw;
            if (!is_array($state) || (int) ($state['socID'] ?? 0) <= 0) {
                continue;
            }
            $changeVid = $this->FindVarByIdent((int) $id, 'stat_tel_DetailedChargeState');
            $out[] = [
                'name' => trim((string) ($state['name'] ?? '')) ?: NRGDASH_Text::t('Vehicle'),
                'socID' => (int) $state['socID'],
                'connected' => (bool) ($state['connected'] ?? false),
                'changedAt' => $this->ChangedAt($changeVid),
                // Reichweite bei aktuellem Ladestand (Tessie-Vertrag 1.5,
                // 28.08.2026) - fuer die "Für mich"-Kennzahl auf der Wallbox-
                // Detailseite (im Krisenfall relevant: "komme ich damit weg?").
                // null bei aelteren Tessie-Versionen oder deaktiviertem
                // Datenpunkt - dann zeigt die Detailseite nur den SOC.
                'rangeKm' => isset($state['rangeKm']) ? (float) $state['rangeKm'] : null,
            ];
        }
        return $out;
    }

    /**
     * Automatisch erkannte Tessie-Fahrzeuge + manuell eingetragene (fuer
     * andere Fabrikate ohne Tessie) - bei Namensgleichheit (Grossschreibung
     * egal) gewinnt die automatische Erkennung, sie ist live und braucht
     * keine Pflege.
     */
    private function AllVehicles(): array
    {
        $auto = $this->discoverTessieVehicles();
        $autoNames = array_map(function ($v) {
            return strtolower($v['name']);
        }, $auto);
        $manual = array_values(array_filter($this->ReadVehicleRows(), function ($v) use ($autoNames) {
            return !in_array(strtolower($v['name']), $autoNames, true);
        }));
        return array_merge($auto, $manual);
    }

    /**
     * Allgemeine Bedingungspruefung fuer "Verbunden"-Variablen (Muster:
     * InverterHubTile CondMet() - erweitert resolvePluggedCondition() um
     * numerische Vergleiche, die AssignVehicles() fuer Wallbox UND Fahrzeug
     * gleichermassen braucht). null = Variable fehlt/ungueltig.
     */
    private function CondMet(int $varID, string $op, string $val): ?bool
    {
        if ($varID <= 0 || !IPS_VariableExists($varID)) {
            return null;
        }
        $v = GetValue($varID);
        switch ($op) {
            case 'eq': return $this->ValEqualsVar($varID, $v, $val);
            case 'ne': return !$this->ValEqualsVar($varID, $v, $val);
            case 'gt': return $this->ValNum($v) > (float) $val;
            case 'ge': return $this->ValNum($v) >= (float) $val;
            case 'lt': return $this->ValNum($v) < (float) $val;
            case 'le': return $this->ValNum($v) <= (float) $val;
            default:   return $this->ValTruthy($v);
        }
    }

    /**
     * ValEquals() plus Profil-Assoziations-Rückübersetzung (27.09.2026,
     * Forum-Fund sirkentucky: "Verbunden"-Bedingung eingetragen, korrelierte
     * trotzdem nie) - bei einer Integer-Variable mit Profil-Assoziationen
     * (z.B. Wallbox-Status 0/1/2 mit Anzeigetext "Getrennt"/"Verbunden"/
     * "Lädt") sieht der Nutzer in der Konsole nur den Anzeigetext und trägt
     * genau den im "Vergleichswert"-Feld ein - GetValue() liefert aber den
     * rohen Zahlenwert, ValEquals() verglich also z.B. 1 gegen "Verbunden"
     * und schlug IMMER fehl, egal wie korrekt konfiguriert. Erst der reine
     * Rohwert-Vergleich, bei Fehlschlag zusätzlich der Rückweg über die
     * Profil-Assoziation (Anzeigetext -> zugehöriger Rohwert).
     */
    private function ValEqualsVar(int $varID, $v, string $val): bool
    {
        if ($this->ValEquals($v, $val)) {
            return true;
        }
        $raw = $this->AssociationRawValue($varID, $val);
        return $raw !== null && $this->ValEquals($v, $raw);
    }

    /**
     * Sucht in den Profil-Assoziationen der Variable (eigenes oder
     * Standard-Profil, siehe VariableSuffix()) einen Anzeigetext, der
     * (ohne Beachtung von Groß-/Kleinschreibung) $label entspricht, und
     * liefert dessen Rohwert als String zurück, sonst null.
     */
    private function AssociationRawValue(int $varID, string $label): ?string
    {
        $v = @IPS_GetVariable($varID);
        if ($v === false) {
            return null;
        }
        $profile = $v['VariableCustomProfile'] !== '' ? $v['VariableCustomProfile'] : $v['VariableProfile'];
        if ($profile === '' || !IPS_VariableProfileExists($profile)) {
            return null;
        }
        $assocs = IPS_GetVariableProfile($profile)['Associations'] ?? [];
        foreach ($assocs as $assoc) {
            if (strcasecmp(trim((string) ($assoc['Name'] ?? '')), trim($label)) === 0) {
                return (string) $assoc['Value'];
            }
        }
        return null;
    }

    private function ValEquals($v, $val): bool
    {
        if (is_bool($v)) {
            return $v === $this->ValTruthy($val);
        }
        if (is_numeric($v) && is_numeric($val)) {
            return ((float) $v) == ((float) $val);
        }
        return strcasecmp(trim((string) $v), trim((string) $val)) === 0;
    }

    private function ValNum($v): float
    {
        return is_bool($v) ? ($v ? 1.0 : 0.0) : (is_numeric($v) ? (float) $v : 0.0);
    }

    private function ValTruthy($v): bool
    {
        if (is_bool($v)) {
            return $v;
        }
        if (is_numeric($v)) {
            return ((float) $v) != 0.0;
        }
        $s = strtolower(trim((string) $v));
        return !($s === '' || $s === '0' || $s === 'false' || $s === 'no' || $s === 'nein');
    }

    /**
     * Zeitpunkt der letzten WERT-Aenderung (IPS' VariableChanged aendert
     * sich nur bei echtem Wertwechsel) - dient als "verbunden seit"-Zeitpunkt
     * fuer die Zeitkorrelation in AssignVehicles(), ganz ohne eigenen
     * Datenpunkt dafuer.
     */
    private function ChangedAt(int $varID): int
    {
        if ($varID <= 0 || !IPS_VariableExists($varID)) {
            return 0;
        }
        $info = @IPS_GetVariable($varID);
        return $info ? (int) $info['VariableChanged'] : 0;
    }

    /**
     * Ordnet eingesteckte Fahrzeuge den Wallbox-Geraeten zu (1:1 aus
     * InverterHubTile::AssignVehicles() uebernommen, Verbund-Absprache
     * 29.07.2026: Wallbox und Fahrzeug melden "verbunden" jeweils fuer sich
     * unabhaengig; da beide praktisch gleichzeitig wechseln, wenn ein Auto
     * eingesteckt wird, dient IPS' VariableChanged-Zeitstempel als
     * Korrelations-Anker. Alle Wallbox-Fahrzeug-Paare innerhalb von
     * MatchToleranceSec werden gebildet, nach zeitlicher Naehe sortiert und
     * eindeutig (1:1) vergeben - so landet bei mehreren Autos/Wallboxen
     * jedes dort, wo es tatsaechlich eingesteckt wurde, ohne dass irgendwo
     * ein Datenpunkt "welches Auto steht hier" existieren muesste.
     * $rows: komplette Geraeteliste (normalizeEntry()-Form, 'function' ===
     * 'wallbox' wird intern gefiltert). Rueckgabe: [Index in $rows => Index
     * in $vehicles].
     */
    /**
     * Spiegelt das Ergebnis unserer bereits bestehenden Fahrzeug-Wallbox-
     * Zuordnung (AssignVehicles()) an die jeweilige Wallbox-Quelle, damit
     * deren eigene Instanz den Fahrzeugnamen ebenfalls sichtbar hat -
     * Anlass war eine Rueckfrage von ChargerHub/Tessie (26.08.2026), ob wir
     * bei einer Zuordnung zusaetzlich einen dummen Setter aufrufen koennen,
     * statt dass jede Wallbox-Quelle eine zweite, potenziell abweichende
     * Korrelation baut (Zustaendigkeit liegt seit dem InverterHubTile-
     * Praezedenzfall, 29.07.2026, exklusiv bei uns).
     *
     * Transport-Dispatch ueber $wallbox['transport'] (30.08.2026, OCPPHub-
     * Anfrage): CHUB_SetVehicleName() fuer ChargerHub-Wallboxen (kein
     * 'transport'-Feld -> Default), OHUBL_SetVehicleName() fuer OCPPHub-
     * Ladepunkte ('transport' === 'ocpp'). function_exists()-Guard je Zweig,
     * damit ein fehlendes/aelteres Partnermodul nicht zum Fatal Error fuehrt.
     *
     * $timeCorrelated (31.08.2026, OCPPHub-Autocharge-Feature): gibt weiter,
     * ob AssignVehicles() eine ECHTE Zeitkorrelation gefunden hat oder nur
     * einen der beiden Sonderfaelle (Ausschlussverfahren ohne geprueften
     * Zeitstempel, siehe deren Docblock) - OCPPHub autorisiert automatisch
     * nur bei true. PFLICHTPARAMETER bei OHUB_SetVehicleName() (Symcons
     * generierte Instanzfunktion ignoriert PHP-Standardwerte, derselbe
     * Fund wie beim OHUB_RemoteStart()-ArgumentCountError vom 31.08.2026) -
     * deshalb hier KEIN Default, CHUB_SetVehicleName() bleibt unveraendert
     * bei 2 Argumenten, da ChargerHub das Feld (noch) nicht angefragt hat.
     */
    private function PublishVehicleNameToChargerHub(array $wallbox, string $vehicleName, bool $timeCorrelated): void
    {
        $instanceID = (int) ($wallbox['instanceID'] ?? 0);
        if ($instanceID <= 0 || !IPS_InstanceExists($instanceID)) {
            return;
        }
        if (($wallbox['transport'] ?? '') === 'ocpp') {
            if (function_exists('OHUBL_SetVehicleName')) {
                @OHUBL_SetVehicleName($instanceID, $vehicleName, $timeCorrelated);
            }
            return;
        }
        if (function_exists('CHUB_SetVehicleName')) {
            @CHUB_SetVehicleName($instanceID, $vehicleName);
        }
    }

    private function AssignVehicles(array $rows, array $vehicles): array
    {
        $tol = max(0, $this->readIntProperty('MatchToleranceSec', self::DEF_MATCH_TOLERANCE));

        $wbConnected = [];
        $wbAllIdx = [];
        foreach ($rows as $i => $row) {
            // normalizeDeviceCategory() statt eines rohen Vergleichs auf
            // 'wallbox' - ChargerHub liefert die Kategorie roh als 'charger'
            // (Verbund-Vertrag CHUB_GetFunctions), nicht als 'wallbox'. Ein
            // wörtlicher Vergleich hat die beiden echten ChargerHub-Instanzen
            // (WB1/WB2, Dietmars Anlage) komplett übersehen - real gefundener
            // Fehler, 29.07.2026, module.html hatte für die Icon-Anzeige
            // längst eine eigene Übersetzung (CONSUMER_TYPE_MAP), nur diese
            // Stelle hier nicht.
            if ($this->normalizeDeviceCategory($row['function'] ?? '') !== 'wallbox') {
                continue;
            }
            $wbAllIdx[] = $i;
            $plugID = (int) ($row['plugStateID'] ?? 0);
            $op = (string) ($row['plugOp'] ?? 'truthy');
            $val = (string) ($row['plugVal'] ?? '');
            if ($this->CondMet($plugID, $op, $val) === true) {
                $wbConnected[$i] = $this->ChangedAt($plugID);
            }
        }

        // Zwei Fahrzeug-Formen: automatisch erkannte Tessie-Fahrzeuge tragen
        // 'connected' bereits fertig berechnet (Verbund-Vertrag
        // TESSIE_GetVehicleState) + 'changedAt' fuer die Zeitkorrelation;
        // manuell eingetragene (Fahrzeuge ohne Tessie) haben stattdessen
        // plugID/plugOp/plugVal und werden ueber CondMet() ausgewertet.
        $vConnected = [];
        foreach ($vehicles as $j => $v) {
            if (array_key_exists('connected', $v)) {
                if ($v['connected'] === true) {
                    $vConnected[$j] = (int) ($v['changedAt'] ?? 0);
                }
                continue;
            }
            if ($this->CondMet((int) $v['plugID'], (string) $v['plugOp'], (string) $v['plugVal']) === true) {
                $vConnected[$j] = $this->ChangedAt((int) $v['plugID']);
            }
        }

        $pairs = [];
        foreach ($wbConnected as $i => $tw) {
            foreach ($vConnected as $j => $tv) {
                $d = abs($tw - $tv);
                if ($tol > 0 && $d > $tol) {
                    continue;
                }
                $pairs[] = ['d' => $d, 'w' => $i, 'v' => $j];
            }
        }
        usort($pairs, function ($a, $b) {
            return $a['d'] <=> $b['d'];
        });

        // Werte sind ['v' => Fahrzeug-Index, 'correlated' => bool] - Letzteres
        // seit 31.08.2026 fuer OCPPHubs OHUBL_SetVehicleName()-Konfidenzflag
        // (Autocharge-Feature): true nur bei echter Zeitkorrelation ueber
        // $pairs unten, false bei den beiden Sonderfaellen weiter unten
        // (reines Ausschlussverfahren, keine geprueften Zeitstempel).
        $map = [];
        $usedV = [];
        foreach ($pairs as $p) {
            if (isset($map[$p['w']]) || isset($usedV[$p['v']])) {
                continue;
            }
            $map[$p['w']] = ['v' => $p['v'], 'correlated' => true];
            $usedV[$p['v']] = true;
        }

        // Physische Eindeutigkeit ueber das Label, nicht die Zeilenzahl -
        // Regression 31.08.2026 (Dietmar: "diesen Fall ... hatten wir doch
        // schon einmal"): bei bewusster Mehrfach-Discovery derselben
        // Wallbox (Testbetrieb ueber ChargerHub UND OCPPHub gleichzeitig,
        // 30.08.2026) zaehlten die beiden Sonderfaelle unten "1 verbundene
        // Wallbox" faelschlich als 2 Zeilen - der Sonderfall griff nicht
        // mehr, Fahrzeugname/SOC verschwanden trotz eindeutiger Lage
        // (derselbe Zaehl-Fehler wie a3a3f19, nur eine Ebene hoeher). Beide
        // Sonderfaelle gruppieren deshalb erst nach Label und zaehlen
        // GRUPPEN statt Zeilen; bei Treffer werden ALLE Zeilen der Gruppe
        // zugeordnet, nicht nur die erste.
        //
        // NACHTRAG selber Tag: die reine trim()-Normalisierung reichte
        // NICHT - Live-Check per php_eval zeigte ChargerHub liefert "WB 2"
        // (mit Leerzeichen), OCPPHub "WB2" (ohne) fuer dieselbe physische
        // Wallbox. Alle Leerraeume raus, nicht nur an den Raendern -
        // beide Schreibweisen sonst weiterhin zwei verschiedene Gruppen.
        $labelOf = function (int $i) use ($rows): string {
            return preg_replace('/\s+/', '', strtolower((string) ($rows[$i]['label'] ?? '')));
        };

        // Sonderfall genau eine VERBUNDENE Wallbox / genau ein VERBUNDENES
        // Fahrzeug (nach Abzug der bereits zeitkorrelierten Paare): auch
        // ohne zeitliche Naehe eindeutig, wer zu wem gehoert - Dietmar,
        // 05.08.2026, real aufgetretener Fall: Auto steckt schon Stunden an
        // der Wallbox, Ladevorgang startet erst spaeter zeitversetzt
        // (geplantes/preisgesteuertes Laden) - der Wallbox-Verbunden-
        // Zeitstempel liegt dann weit ausserhalb von MatchToleranceSec,
        // obwohl die Zuordnung nach Ausschlussverfahren trotzdem eindeutig
        // ist. Ergaenzt den bestehenden Sonderfall unten (dort: insgesamt
        // nur 1 Wallbox/1 Fahrzeug konfiguriert), dieser hier greift auch
        // bei mehreren registrierten Wallboxen/Fahrzeugen, solange gerade
        // nur je eine(r) davon ueberhaupt verbunden ist.
        $wbRemaining = array_diff_key($wbConnected, $map);
        $vRemaining = array_diff_key($vConnected, $usedV);
        $wbRemainingGroups = [];
        foreach (array_keys($wbRemaining) as $i) {
            $wbRemainingGroups[$labelOf($i)][] = $i;
        }
        if (count($wbRemainingGroups) === 1 && count($vRemaining) === 1) {
            $vIdx = array_key_first($vRemaining);
            foreach (reset($wbRemainingGroups) as $i) {
                $map[$i] = ['v' => $vIdx, 'correlated' => false];
            }
        }

        // Sonderfall genau eine Wallbox / genau ein Fahrzeug: die Lage ist
        // auch ohne Zeitkorrelation eindeutig - hier darf die Verbunden-
        // Bedingung des Fahrzeugs sogar fehlen.
        $wbGroups = [];
        foreach ($wbAllIdx as $i) {
            $wbGroups[$labelOf($i)][] = $i;
        }
        if (count($map) === 0 && count($wbGroups) === 1 && count($vehicles) === 1) {
            $groupIdxs = reset($wbGroups);
            $wbState = false;
            foreach ($groupIdxs as $i) {
                $row = $rows[$i];
                $s = $this->CondMet(
                    (int) ($row['plugStateID'] ?? 0),
                    (string) ($row['plugOp'] ?? 'truthy'),
                    (string) ($row['plugVal'] ?? '')
                );
                // null (kein plugStateID konfiguriert) laesst durch wie
                // bisher, true gewinnt sofort - false von EINER Quelle darf
                // eine andere Quelle derselben physischen Wallbox nicht
                // blockieren.
                if ($s === true) {
                    $wbState = true;
                    break;
                }
                if ($s === null) {
                    $wbState = null;
                }
            }
            $vState = array_key_exists('connected', $vehicles[0])
                ? $vehicles[0]['connected']
                : $this->CondMet((int) $vehicles[0]['plugID'], (string) $vehicles[0]['plugOp'], (string) $vehicles[0]['plugVal']);
            if ($wbState !== false && $vState !== false) {
                foreach ($groupIdxs as $i) {
                    $map[$i] = ['v' => 0, 'correlated' => false];
                }
            }
        }

        return $map;
    }

    /**
     * Zuletzt bekannter Discovery-Stand, ohne erneut abzufragen - für den
     * Konsum durch die HTML-Kachel (Phase 2).
     */
    public function GetDevices(): array
    {
        // ReadAttributeString() kann in seltenen Kernel-Uebergangszustaenden
        // (z.B. waehrend eines Modul-Reloads, wenn ein MessageSink()-Event
        // die Instanz erreicht, bevor sie wieder vollstaendig angebunden ist)
        // 'false' statt eines Strings liefern - json_decode() wirft dann in
        // PHP 8 einen TypeError statt nur eine Warnung. is_string()-Wache
        // davor, statt das nur nach dem Decode abzufangen (real aufgetreten,
        // 30.07.2026, ausgeloest durch einen Modul-Reload waehrend eines
        // MeterHub-Wertupdates).
        $json = (string) $this->ReadAttributeString('DeviceCache');
        $data = is_string($json) ? json_decode($json, true) : null;
        return is_array($data) ? $data : [];
    }

    public function GetDiagnostics(): array
    {
        $json = (string) $this->ReadAttributeString('DiagnosticsCache');
        $data = is_string($json) ? json_decode($json, true) : null;
        return is_array($data) ? $data : [];
    }

    /**
     * Diagnose-Verträge sind bewusst NICHT ins gemeinsame Geräte-Schema
     * gemischt (normalizeEntry()/functionCategory()) - sie tragen keinen
     * function-Wert und gehören fachlich zu einer eigenen Instanz statt
     * einem Fluss-Icon. Ursprünglicher Anbieter: IHUBMON_GetDiagnostics
     * (InverterHubMonitor) - bleibt als Fallback bestehen, falls doch mal
     * installiert. Seit Dietmar diese Instanz gelöscht hat ("möchte nicht so
     * viele Instanzen verwalten", gleicher Grund wie beim Sankey/MPPT-Fix,
     * 28./29.07.2026), berechnen wir alle drei Diagnose-Typen selbst
     * (computeOwnDiagnostics()) direkt über die InverterHub-KERNINSTANZ.
     * Jeder Eintrag bleibt generisch (type/label/level/threshold/reason +
     * Referenzen/Werte je Typ), das Rendering in module.html iteriert
     * type-neutral, unveraendert.
     */
    private function discoverDiagnostics(): array
    {
        // Isolierte Demo (09.09.2026, Dietmar: "in der Demo Automatik auch
        // immer wieder mal die Gesundheit von Solar einblenden") - die Demo
        // hat keine echte InverterHub-Instanz, computeOwnDiagnostics() liefert
        // dort also immer leer. computeDemoDiagnostics() erzeugt stattdessen
        // eine plausible, aus dem manuellen Solar-Wert abgeleitete Diagnose,
        // damit das Diagnose-Panel in der Vorfuehrung etwas zu zeigen hat.
        if ($this->readBoolProperty('DemoIsolated', false)) {
            return $this->computeDemoDiagnostics();
        }

        $results = [];
        if (function_exists('IHUBMON_GetDiagnostics')) {
            foreach (IPS_GetInstanceListByModuleID(NRGDASH_GUID_INVERTERHUBMON) as $id) {
                $data = IHUBMON_GetDiagnostics($id);
                if (!is_array($data) || !isset($data['entries']) || !is_array($data['entries'])) {
                    continue;
                }
                foreach ($data['entries'] as $entry) {
                    if (!is_array($entry) || !isset($entry['type'])) {
                        continue;
                    }
                    $entry['source']     = 'inverterhubmonitor';
                    $entry['instanceID'] = $data['instanceID'] ?? $id;
                    $results[] = $entry;
                }
            }
        }
        if (count($results) === 0) {
            foreach ($this->computeOwnDiagnostics() as $entry) {
                $entry['source'] = 'nrgdashboard';
                $results[] = $entry;
            }
        }
        return array_merge($results, $this->meterHubDiagnostics());
    }

    /**
     * MeterHub-Diagnose (MHUB_GetDiagnostics 1.0, 12.09.2026) - z. B.
     * "Richtung Netzanschluss" (Zaehler verkehrt herum). Bewertung trifft
     * MeterHub (level), hier nur durchreichen; Eintraege ohne Bewertung
     * (level null = keine Vergleichsquelle) bleiben weg, sie sagen nichts aus.
     * MeterHub zwischenspeichert 30 min, der Aufruf ist also guenstig.
     */
    private function meterHubDiagnostics(): array
    {
        $results = [];
        if (!function_exists('MHUB_GetDiagnostics')) {
            return $results;
        }
        foreach (IPS_GetInstanceListByModuleID(NRGDASH_GUID_METERHUB) as $id) {
            $data = @MHUB_GetDiagnostics($id);
            if (!is_array($data) || !isset($data['entries']) || !is_array($data['entries'])) {
                continue;
            }
            foreach ($data['entries'] as $entry) {
                if (!is_array($entry) || !isset($entry['type']) || ($entry['level'] ?? null) === null) {
                    continue;
                }
                $entry['source']     = 'meterhub';
                $entry['instanceID'] = $data['instanceID'] ?? $id;
                $results[] = $entry;
            }
        }
        return $results;
    }

    /**
     * Synthetische Solar-Diagnose fuer die isolierte Demo (09.09.2026) -
     * dieselben drei Anzeige-Typen wie computeOwnDiagnostics() (Ertrag vs.
     * Erwartung, MPPT-Strangvergleich, Isolationswiderstand), aber ohne
     * echte InverterHub-Instanz: die "Erwartung"/Strang-/Riso-Werte werden
     * aus dem aktuellen manuellen Solar-Messwert (ManualPvID) mit kleiner,
     * bei jedem Discover()-Lauf neu gewuerfelter Abweichung abgeleitet -
     * meist "unauffaellig", gelegentlich "auffaellig", damit die
     * Diagnose-Anzeige in der Vorfuehrung auch mal etwas zu zeigen hat.
     * Reines Demo-Feature, laeuft NIE bei einer echten Anlage (nur bei
     * DemoIsolated=true).
     */
    private function computeDemoDiagnostics(): array
    {
        $entries = [];
        $pvVid = $this->readIntProperty('ManualPvID', 0);
        if ($pvVid <= 0 || !IPS_VariableExists($pvVid)) {
            return $entries;
        }
        $measured = (float) GetValue($pvVid);
        if ($measured <= 50.0) {
            return $entries; // nachts/kein Ertrag: keine sinnvolle Aussage
        }

        $factor = mt_rand(78, 108) / 100;
        $expected = $measured / $factor;
        $ratio = $expected > 0 ? $measured / $expected : 1.0;
        if ($ratio < 0.5) {
            $level = 'kritisch';
            $reason = NRGDASH_Text::t('Measured yield is below 50 % of expectation — soiling or defect possible.');
        } elseif ($ratio < 0.8) {
            $level = 'auffaellig';
            $reason = NRGDASH_Text::t('Measured yield is below 80 % of expectation.');
        } else {
            $level = 'normal';
            $reason = '';
        }
        $entries[] = [
            'type' => 'yield_vs_forecast', 'label' => NRGDASH_Text::t('Solar yield'), 'level' => $level, 'unit' => 'W',
            'measured' => round($measured), 'expected' => round($expected), 'reason' => $reason,
        ];

        $split = mt_rand(44, 56) / 100;
        $strings = [1 => $measured * $split, 2 => $measured * (1 - $split)];
        $maxV = max($strings);
        $diffRatio = $maxV > 0 ? (max($strings) - min($strings)) / $maxV : 0;
        $entries[] = [
            'type' => 'mppt_string_compare', 'label' => NRGDASH_Text::t('MPPT string comparison'),
            'level' => $diffRatio > 0.3 ? 'auffaellig' : 'normal', 'unit' => 'W',
            'stringValues' => array_map(fn ($v) => round($v), $strings),
            'reason' => $diffRatio > 0.3 ? NRGDASH_Text::t('One string delivers considerably less than the other.') : '',
        ];

        $riso = mt_rand(800, 1400);
        $entries[] = [
            'type' => 'riso', 'label' => NRGDASH_Text::t('Insulation resistance'), 'unit' => 'kΩ',
            'level' => $riso < 500 ? 'kritisch' : ($riso < 1000 ? 'auffaellig' : 'normal'),
            'measuredValue' => $riso, 'threshold' => 1000,
            'reason' => $riso < 1000 ? NRGDASH_Text::t('Insulation resistance close to the warning threshold.') : '',
        ];

        return $entries;
    }

    /**
     * Eigene Gesundheits-/Diagnose-Berechnung, unabhaengig von
     * InverterHubMonitor - 1:1 dieselbe Bewertungslogik wie deren
     * GetDiagnostics() (Schwellen/Formeln unveraendert uebernommen, mit der
     * InverterHub-Sitzung abgestimmt, 29.07.2026), nur die Datenherkunft ist
     * jetzt die InverterHub-KERNINSTANZ statt eines Diagnose-Zwischenmoduls.
     * Nur bei genau einer InverterHub-Instanz (sonst waere die Zuordnung von
     * Einstrahlung/PVF-Instanz/Riso-Schwelle zu "welchem" WR nicht eindeutig
     * - dieselbe Automatik-Konvention wie ueberall sonst im Verbund).
     */
    private function computeOwnDiagnostics(): array
    {
        $entries = [];
        $ihub = $this->singleInverterHubCoreID();
        if ($ihub <= 0 || !function_exists('IHUB_GetFunctions')) {
            return $entries;
        }
        $data = @IHUB_GetFunctions($ihub);
        if (!is_array($data)) {
            return $entries;
        }

        // 1) Ertrag vs. PV-Prognose - GEMESSENE Einstrahlung x
        // Generatorparameter, NIE PVF_GetForecast (Wetterfehler wuerde sonst
        // als Anlagenfehler ausgewiesen - Verbund-Konvention, siehe
        // InverterHub/CLAUDE.md "Diagnose = GEMESSENE Einstrahlung ...").
        $irr = $this->resolveIrradianceID();
        $pvVid = (int) ($data['pvPowerID'] ?? 0);
        if ($irr > 0 && IPS_VariableExists($irr) && $pvVid > 0) {
            $pvf = $this->PvfModel();
            if ($pvf !== null) {
                $measuredW = (float) GetValue($pvVid);
                $expectedW = (float) GetValue($irr) * $pvf['totalKwp'] * $pvf['pr'];
                if ($expectedW > 200.0) {
                    $ratio = $measuredW / $expectedW;
                    if ($ratio < 0.5) {
                        $level = 'kritisch';
                        $reason = NRGDASH_Text::t('Measured yield is below 50 % of expectation — soiling or defect possible.');
                    } elseif ($ratio < 0.8) {
                        $level = 'auffaellig';
                        $reason = NRGDASH_Text::t('Measured yield is below 80 % of expectation.');
                    } else {
                        $level = 'normal';
                        $reason = NRGDASH_Text::t('Yield within the expected range.');
                    }
                } else {
                    $level = null;
                    $reason = NRGDASH_Text::t('Expected power too low for an assessment (dusk/heavily overcast).');
                }
                $entries[] = [
                    'type' => 'yield_vs_forecast',
                    'label' => NRGDASH_Text::t('Yield vs. forecast'),
                    'measuredPowerID' => $pvVid,
                    'expected' => round($expectedW, 0),
                    'unit' => 'W',
                    'level' => $level,
                    'threshold' => 0.8,
                    'reason' => $reason,
                ];
            }
        }

        // 2) MPPT-Strangvergleich - nur ab mindestens 2 Straengen sinnvoll.
        $stringIDs = [];
        foreach ([1, 2, 3, 4] as $n) {
            $vid = $this->FindVarByIdent($ihub, 'mppt' . $n . '_power');
            if ($vid > 0) {
                $stringIDs[$n] = $vid;
            }
        }
        if (count($stringIDs) >= 2) {
            $vals = [];
            foreach ($stringIDs as $n => $vid) {
                $vals[$n] = (float) GetValue($vid);
            }
            $max = max($vals);
            if ($max > 100.0) {
                $level = 'normal';
                $reason = NRGDASH_Text::t('All strings in the expected ratio to each other.');
                foreach ($vals as $n => $v) {
                    if ($v < 0.5 * $max) {
                        $level = 'auffaellig';
                        $reason = NRGDASH_Text::t('MPPT %s is considerably below the other strings — shading or defect possible.', $n);
                        break;
                    }
                }
            } else {
                $level = null;
                $reason = NRGDASH_Text::t('Generation too low for an assessment.');
            }
            $entries[] = [
                'type' => 'mppt_string_compare',
                'label' => NRGDASH_Text::t('MPPT string comparison'),
                'stringPowerIDs' => $stringIDs,
                'unit' => 'W',
                'level' => $level,
                'threshold' => 0.5,
                'reason' => $reason,
            ];
        }

        // 3) Isolationswiderstand (Riso) - Bewertung NUR mit vom Nutzer
        // gesetzter Schwelle (kein Herstellerdefault ohne Bestaetigung).
        $risoVid = $this->FindVarByIdent($ihub, 'riso');
        if ($risoVid > 0) {
            $warn = $this->readIntProperty('RisoWarnKOhm', 0);
            $val = (float) GetValue($risoVid);
            if ($warn > 0) {
                $level = ($val < $warn) ? 'kritisch' : 'normal';
                $reason = ($val < $warn)
                    ? NRGDASH_Text::t('Insulation resistance is below the configured threshold (%s kΩ).', $warn)
                    : NRGDASH_Text::t('Insulation resistance above the configured threshold.');
            } else {
                $level = null;
                $reason = NRGDASH_Text::t('No threshold configured (instance settings) — assessment not possible.');
            }
            $entries[] = [
                'type' => 'riso',
                'label' => NRGDASH_Text::t('Insulation resistance'),
                'measuredID' => $risoVid,
                'unit' => 'kΩ',
                'level' => $level,
                'threshold' => $warn ?: null,
                'reason' => $reason,
            ];
        }

        return $entries;
    }

    /**
     * Eigene Property gewinnt; sonst - bei genau einer NRGDashboardPVMonitor-
     * Instanz - deren "IrradianceID" mitlesen (Dietmar, 29.07.2026: "möchte
     * Einstrahlungswerte nicht mehr als einmal irgendwo eintragen"). Direktes
     * Lesen einer Schwester-Instanz-Property ist hier bewusst in Ordnung -
     * beide Kacheln leben im selben Repo/derselben Suite, das ist keine
     * Kopplung an ein fremdes Modul, die einen *_GetFunctions()-Vertrag
     * bräuchte.
     */
    private function resolveIrradianceID(): int
    {
        $own = $this->readIntProperty('IrradianceID', 0);
        if ($own > 0 && IPS_VariableExists($own)) {
            return $own;
        }
        $ids = @IPS_GetInstanceListByModuleID(NRGDASH_GUID_MONITOR);
        if (is_array($ids) && count($ids) === 1) {
            $vid = (int) @IPS_GetProperty((int) $ids[0], 'IrradianceID');
            if ($vid > 0 && IPS_VariableExists($vid)) {
                return $vid;
            }
        }
        return 0;
    }

    /** Eigene Property gewinnt; sonst automatisch bei genau einer
     *  installierten TibberGridReward-Instanz (analog resolveIrradianceID()). */
    // Zwischen zwei erfolglosen HTTP-Versuchen mindestens 1 Tag warten
    // (Seite down/kein Internet) - der taegliche Timer wuerde sonst bei
    // dauerhaftem Fehler jeden Tag erneut probieren, was fuer diese
    // Quartalsdaten voellig ausreicht.
    private const BDEW_RETRY_SECONDS = 24 * 60 * 60;
    // Ein gespeicherter Wert gilt nach 100 Tagen als faellig fuer eine
    // Auffrischung (BDEW veroeffentlicht ca. alle 90 Tage/vierteljaehrlich,
    // etwas Puffer falls die Seite mal spaeter aktualisiert wird).
    private const BDEW_REFRESH_SECONDS = 100 * 24 * 60 * 60;

    /**
     * Vom Timer taeglich aufgerufen (oeffentlich, siehe RegisterTimer in
     * Create()). Holt einen neuen BDEW-Wert nur, wenn der letzte gespeicherte
     * Eintrag faellig ist UND der letzte Versuch lang genug her ist -
     * dieselbe Drossel-Idee wie TibberGridReward::GetPriceCurve() fuers
     * eigene Preis-Nachladen (kein Dauerfeuer bei anhaltendem Fehlschlag).
     */
    public function CheckBdewPrice(): void
    {
        $history = json_decode((string) $this->ReadAttributeString('BdewPriceHistory'), true);
        $history = is_array($history) ? $history : [];
        $latest = end($history);
        $latestAge = $latest ? (time() - (int) $latest['fetchedAt']) : PHP_INT_MAX;
        if ($latestAge < self::BDEW_REFRESH_SECONDS) {
            return;
        }
        $lastTry = (int) $this->ReadAttributeInteger('BdewLastTry');
        if (time() - $lastTry < self::BDEW_RETRY_SECONDS) {
            return;
        }
        $this->WriteAttributeInteger('BdewLastTry', time());
        $price = $this->FetchBdewPrice();
        if ($price === null) {
            $this->SendDebug(__FUNCTION__, NRGDASH_Text::t('BDEW retrieval failed, next attempt in %ss', self::BDEW_RETRY_SECONDS), 0);
            return;
        }
        $history[] = ['fetchedAt' => time(), 'priceCtPerKWh' => $price];
        // Nie mehr als 40 Eintraege behalten (~10 Jahre Quartalshistorie) -
        // reine Vorsicht gegen unbegrenztes Wachstum, kein aktueller Bedarf.
        if (count($history) > 40) {
            $history = array_slice($history, -40);
        }
        $this->WriteAttributeString('BdewPriceHistory', json_encode($history));
        $this->SendDebug(__FUNCTION__, NRGDASH_Text::t('New BDEW average price saved: %s ct/kWh', $price), 0);
    }

    /**
     * Liest den aktuellen Strompreis-Durchschnitt fuer Haushaltskunden von
     * der BDEW-Uebersichtsseite (bdew.de) - bewusst NICHT das quartalsweise
     * veroeffentlichte PDF (kein verlaesslicher PHP-PDF-Textextraktor ohne
     * Zusatzbibliothek), sondern die HTML-Seite selbst, die die aktuelle
     * Kennzahl schon als Klartext-Satz enthaelt: "Der durchschnittliche
     * Strompreis fuer Haushalte ... betraegt ... durchschnittlich XX,X
     * ct/kWh" (Stand 28.08.2026 lebend geprueft). Liefert null bei jedem
     * Fehler (Netzwerk, HTTP-Fehler, Satz nicht gefunden - z.B. nach einem
     * Wortlaut-Wechsel der Seite) - dann bleibt der zuletzt gespeicherte
     * Wert einfach stehen, es wird nichts erfunden.
     */
    private function FetchBdewPrice(): ?float
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://www.bdew.de/service/daten-und-grafiken/bdew-strompreisanalyse/');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (IP-Symcon NRGDashboard)');
        $html = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($html === false || $code >= 400) {
            $this->SendDebug(__FUNCTION__, NRGDASH_Text::t('HTTP %s %s', $code, $err), 0);
            return null;
        }
        // Zahl vor "ct/kWh" im Satz mit "durchschnittlich" - deutsches
        // Dezimalkomma. Bewusst kein starres Vollsatz-Match (Wortlaut kann
        // leicht variieren), nur die fuer uns entscheidende Zahl-Einheit-
        // Kombination in Satznaehe von "Haushalt"+"durchschnittlich".
        if (preg_match('/Haushalt[^.]{0,200}?durchschnittlich\s+(\d+[,.]\d+)\s*ct\/?kWh/us', $html, $m)
            || preg_match('/durchschnittlich\s+(\d+[,.]\d+)\s*ct\/?kWh[^.]{0,200}?Haushalt/us', $html, $m)) {
            $price = (float) str_replace(',', '.', $m[1]);
            // Grobe Plausibilitaetsgrenze (20-80 ct/kWh) - ein Wert weit
            // ausserhalb deutet auf einen falsch getroffenen Satz hin (z.B.
            // Industriepreis oder ein Datum), lieber ablehnen als falsch
            // uebernehmen.
            if ($price >= 20 && $price <= 80) {
                return $price;
            }
            $this->SendDebug(__FUNCTION__, NRGDASH_Text::t('Found value implausible: %s', $price), 0);
        }
        return null;
    }

    /** Zuletzt gespeicherter BDEW-Wert + Alter in Tagen, oder null ohne
     *  jeden Eintrag (noch nie erfolgreich abgerufen). */
    private function CurrentBdewPrice(): ?array
    {
        $history = json_decode((string) $this->ReadAttributeString('BdewPriceHistory'), true);
        $latest = is_array($history) ? end($history) : false;
        if (!$latest) {
            return null;
        }
        return [
            'priceCtPerKWh' => (float) $latest['priceCtPerKWh'],
            'ageDays' => (int) floor((time() - (int) $latest['fetchedAt']) / 86400),
        ];
    }

    private function TibberInstanceID(): int
    {
        $own = $this->readIntProperty('TibberInstance', 0);
        if ($own > 0 && @IPS_InstanceExists($own)) {
            return $own;
        }
        return $this->pickSingleActiveInstance(@IPS_GetInstanceListByModuleID(NRGDASH_GUID_TIBBERGRIDREWARD));
    }

    /**
     * Automatische Partner-Erkennung (Dietmar, 12.09.2026: "Warum wechselt
     * der Netzzaehler nicht von kWh zu Preis?" - neben der echten Tibber-
     * Instanz gab es eine inaktive "Demo-Backend"-Instanz; die Erkennung
     * verlangte GENAU EINE Instanz und lieferte 0, der Preis fiel auf die
     * BDEW-Naeherung mit einem Tagespunkt zurueck). Jetzt: eine Instanz ->
     * diese; mehrere -> die einzige AKTIVE (Status 102); mehrere aktive -> 0
     * (nicht raten, dann gilt die Instanz-Eigenschaft). Gilt fuer alle
     * automatisch gesuchten Partnermodule dieser Kachel.
     */
    private function pickSingleActiveInstance($ids): int
    {
        if (!is_array($ids) || count($ids) === 0) {
            return 0;
        }
        if (count($ids) === 1) {
            return (int) $ids[0];
        }
        $active = array_values(array_filter($ids, function ($id) {
            return @IPS_InstanceExists((int) $id) && (int) (IPS_GetInstance((int) $id)['InstanceStatus'] ?? 0) === 102;
        }));
        return count($active) === 1 ? (int) $active[0] : 0;
    }

    /**
     * Grid-Reward-Erloes heute (EUR) - liest die beiden dafuer vorgesehenen
     * Statusvariablen der TibberGridReward-Instanz direkt (Idents
     * 'GridRewardEnergyToday' [kWh] und 'GridRewardEffectiveRate' [ct/kWh],
     * beide fest in deren MaintainVariable()-Aufrufen benannt). KEIN
     * dokumentierter *_Get*-Vertrag dafuer vorhanden (anders als
     * GetPriceCurve()/GetActiveControls()) - bewusst trotzdem gelesen, weil
     * beide Variablen offensichtlich fuer genau diesen Zweck (Anzeige des
     * Grid-Reward-Ertrags) gedacht sind, aber als roher Ident-Zugriff
     * FRAGILER als ein formaler Vertrag: aendert TibberGridReward die
     * Idents, faellt das hier still auf null zurueck (kein Fehler, nur
     * fehlende Kennzahl) statt zu brechen.
     */
    private function GridRewardEarningsTodayEUR(): ?float
    {
        $id = $this->TibberInstanceID();
        if ($id <= 0) {
            return null;
        }
        $energyVid = $this->FindVarByIdent($id, 'GridRewardEnergyToday');
        $rateVid = $this->FindVarByIdent($id, 'GridRewardEffectiveRate');
        if ($energyVid <= 0 || $rateVid <= 0) {
            return null;
        }
        $energyKWh = (float) @GetValue($energyVid);
        $rateCt = (float) @GetValue($rateVid);
        if ($energyKWh <= 0) {
            return null;
        }
        return $energyKWh * $rateCt / 100;
    }

    /**
     * Preis-Slots (ct/kWh brutto) fuer den ausgewaehlten Tag - duennes
     * Kompatibilitaets-Wrapper um PriceSlotsForRange() (31.08.2026, siehe
     * dort), bestehende Aufrufer unveraendert.
     */
    private function PriceSlotsForDay(int $dayStart, int $dayEnd): array
    {
        return $this->PriceSlotsForRange($dayStart, $dayEnd);
    }

    /**
     * Preis-Slots (ct/kWh brutto) fuer einen BELIEBIGEN Zeitraum - Tag,
     * Monat, Jahr, Lebenszeit (31.08.2026, MeterHub-Anfrage: Kostenauswertung
     * ueber Zeit fuer Sammelkategorien wie "Beleuchtung"). function_exists()-
     * Wache: das Modul darf ohne TibberGridReward voll funktionsfaehig
     * bleiben (Verbund-Konvention, kein Partnermodul vorausgesetzt).
     *
     * Zwei Quellen KOMBINIERT statt alles-oder-nichts: Tibber liefert nur
     * echte Slots fuer heute/nahe Zukunft (kein Preis-Archiv der Vergangenheit
     * bei uns) - genau dieser Ausschnitt wird bevorzugt uebernommen. Fuer
     * jeden Zeitabschnitt, den Tibber NICHT abdeckt (z.B. der Rest eines
     * angefragten Monats/Jahres), fuellt BdewHistorySlots() aus der bei uns
     * gespeicherten BDEW-Preishistorie auf - echte, zeitlich zutreffende
     * Quartalswerte statt eines einzigen flachen Naeherungswerts fuer den
     * gesamten Zeitraum (Verbesserung auch fuer den bisherigen Tagesfall:
     * ein Monatswechsel des BDEW-Werts mitten am Tag wurde vorher ignoriert).
     */
    private function PriceSlotsForRange(int $from, int $to): array
    {
        $slots = $this->RealPriceSlotsForRange($from, $to);
        // Isolierte Demo (10.09.2026, Dietmar: "schon wieder keine
        // Preiskurve sichtbar", dann "warum kopierst Du nicht einfach die
        // Original Tibber Preise?") - Dietmars eigene TibberGridReward-
        // Instanz laeuft auf DEMSELBEN Symcon wie die Demo-Kachel, ist also
        // ganz normal ueber TIBBERGR_GetPriceCurve() erreichbar. Deshalb
        // erst die ECHTEN Quellen versuchen (Tibber, sonst BDEW) wie bei
        // jeder anderen Instanz auch - der Strompreis ist keine private
        // Anlagen-Kennzahl, gegen die "kein Live-Messwert in der Demo"-
        // Regel (Discover()) spricht hier nichts. Nur wenn das (mangels
        // Tibber-Instanz UND mit hoechstens einem BDEW-Slot pro Tag) zu
        // duenn fuer eine sichtbare Sparkline bleibt, springt die isolierte
        // Demo auf eine synthetische Naeherungskurve.
        if (count($slots) < 2 && $this->readBoolProperty('DemoIsolated', false)) {
            return $this->demoPriceSlots($from, $to);
        }
        return $slots;
    }

    /**
     * Eigene Bezugspreise (brutto, ct/kWh) aus dem Formular, aufsteigend nach Gueltig-ab: [[ts, ct], ...]. Die Liste PurchasePriceList
     * hat Vorrang; ist sie leer, gilt der aeltere Einzelwert PurchasePriceCt (>0) ab jeher. Leer = kein eigener Preis konfiguriert.
     */
    private function OwnPurchasePrices(): array
    {
        $out = [];
        $rows = json_decode($this->ReadPropertyString('PurchasePriceList'), true);
        foreach ((is_array($rows) ? $rows : []) as $r) {
            $ct = (float) str_replace(',', '.', (string) ($r['PriceCt'] ?? 0));
            $d = trim((string) ($r['ValidFrom'] ?? ''));
            $ts = ($d !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) ? (int) strtotime($d . ' 00:00:00') : (($d === '') ? 0 : -1);
            if ($ct > 0 && $ts >= 0) {
                $out[] = [$ts, $ct];
            }
        }
        if (!$out) {
            $legacy = $this->readFloatProperty('PurchasePriceCt', 0.0);
            if ($legacy > 0) {
                $out[] = [0, $legacy];
            }
        }
        usort($out, static function ($a, $b) { return $a[0] <=> $b[0]; });
        return $out;
    }

    /** Eigener Preis zum Zeitpunkt $ts (ct/kWh) oder null, wenn davor kein Eintrag gilt. */
    private function OwnPurchasePriceAt(array $own, int $ts): ?float
    {
        $v = null;
        foreach ($own as [$from, $ct]) {
            if ($ts >= $from) {
                $v = $ct;
            }
        }
        return $v;
    }

    private function RealPriceSlotsForRange(int $from, int $to): array
    {
        // Eigener Bezugspreis hat Vorrang (Reihenfolge: eigenes Feld > EMS-Verlauf (nur Ladesitzungen) > Tibber > BDEW). Fuer Zeitraeume vor
        // dem ersten Gueltig-ab-Datum greift die uebrige Kette.
        $own = $this->OwnPurchasePrices();
        if (!$own) {
            return $this->ExternalPriceSlotsForRange($from, $to);
        }
        $slots = [];
        $firstFrom = $own[0][0];
        if ($from < $firstFrom) {
            foreach ($this->ExternalPriceSlotsForRange($from, min($to, $firstFrom)) as $s) {
                $slots[] = $s;
            }
        }
        $bounds = [max($from, $firstFrom)];
        foreach ($own as [$f, $ct]) {
            if ($f > $from && $f < $to) {
                $bounds[] = $f;
            }
        }
        $bounds[] = $to;
        $bounds = array_values(array_unique($bounds));
        sort($bounds);
        for ($i = 0; $i + 1 < count($bounds); $i++) {
            $a = $bounds[$i];
            $b = $bounds[$i + 1];
            if ($b <= $a || $a < $firstFrom) {
                continue;
            }
            $ct = $this->OwnPurchasePriceAt($own, $a);
            if ($ct !== null) {
                $slots[] = ['start' => $a, 'end' => $b, 'price' => $ct, 'own' => true];
            }
        }
        return $slots;
    }

    /**
     * Bezugspreis-Verlauf aus dem EMS (EMS_GetPurchasePriceHistory, Vertrag purchaseprice 1.x), je Viertelstunde:
     * [{start, end, price (ct/kWh brutto), ems: true, src}]. Nur Slots mit bekanntem Preis (priceCt null -> naechste Quelle der Kette,
     * je Slot). Ohne EMS-Instanz (Modul-GUID), ohne Funktion oder bei tarifart 'keiner' leer. Hoechstens 62 Tage je Abruf; die
     * Stuecke werden im Instanz-Puffer zwischengespeichert (vergangene Zeitraeume lange, heute/Zukunft 10 Minuten), damit ein
     * Neuzeichnen nicht jedes Mal das EMS fragt. Rueckblick begrenzt auf 400 Tage - aeltere Zeitraeume nutzen die uebrige Kette.
     */
    private function EmsPriceSlotsForRange(int $from, int $to): array
    {
        if (!function_exists('EMS_GetPurchasePriceHistory') || $to <= $from) {
            return [];
        }
        $ems = $this->pickSingleActiveInstance(@IPS_GetInstanceListByModuleID(NRGDASH_GUID_EMS));
        if ($ems <= 0) {
            return [];
        }
        $now = time();
        $from = max($from, $now - 400 * 86400);
        if ($to <= $from) {
            return [];
        }
        $cache = json_decode((string) $this->GetBuffer('EmsPriceCache'), true);
        $cache = is_array($cache) ? $cache : [];
        $out = [];
        $changed = false;
        $chunkSec = 31 * 86400;   // je Abruf deutlich unter dem EMS-Limit von 62 Tagen
        for ($a = $from; $a < $to; $a += $chunkSec) {
            $b = min($to, $a + $chunkSec);
            // Schluessel auf Tagesgrenzen gerundet, damit Neuzeichnen denselben Eintrag trifft
            $ka = (int) strtotime(date('Y-m-d', $a) . ' 00:00:00');
            $kb = min($to, (int) strtotime('+1 day', (int) strtotime(date('Y-m-d', $b - 1) . ' 00:00:00')));
            $key = $ka . '-' . $kb;
            $ttl = ($kb < $now - 86400) ? 86400 : 600;
            if (!isset($cache[$key]) || ($now - (int) ($cache[$key]['t'] ?? 0)) > $ttl) {
                try {
                    $h = @EMS_GetPurchasePriceHistory($ems, $ka, $kb);
                } catch (\Throwable $e) {
                    $h = null;
                }
                if (is_string($h)) {
                    $h = json_decode($h, true);
                }
                $rows = [];
                if (is_array($h) && strpos((string) ($h['contractVersion'] ?? '1'), '1') === 0
                    && ($h['tarifart'] ?? 'keiner') !== 'keiner' && !empty($h['slots']) && is_array($h['slots'])) {
                    foreach ($h['slots'] as $sl) {
                        if (is_array($sl) && isset($sl['start'], $sl['end']) && ($sl['priceCt'] ?? null) !== null) {
                            $rows[] = [(int) $sl['start'], (int) $sl['end'], round((float) $sl['priceCt'], 3), (string) ($sl['quelle'] ?? '')];
                        }
                    }
                }
                $cache[$key] = ['t' => $now, 'r' => $rows];
                $changed = true;
            }
            foreach ($cache[$key]['r'] as [$s0, $e0, $pc, $q]) {
                if ($e0 > $from && $s0 < $to) {
                    $out[$s0] = ['start' => $s0, 'end' => $e0, 'price' => $pc, 'ems' => true, 'src' => $q];
                }
            }
        }
        if ($changed) {
            // nur die juengsten 6 Stuecke behalten (Puffergroesse)
            uasort($cache, static function ($x, $y) { return ($y['t'] ?? 0) <=> ($x['t'] ?? 0); });
            $this->SetBuffer('EmsPriceCache', json_encode(array_slice($cache, 0, 6, true)));
        }
        ksort($out);
        return array_values($out);
    }

    /** Teile der Slots, die NICHT von den (nach Start sortierten) Fremd-Slots $cover ueberdeckt sind. */
    private function PriceSlotsMinusCover(array $slots, array $cover): array
    {
        $out = [];
        foreach ($slots as $s) {
            $segs = [[(int) $s['start'], (int) $s['end']]];
            foreach ($cover as $c) {
                $next = [];
                foreach ($segs as [$a, $b]) {
                    if ($c['end'] <= $a || $c['start'] >= $b) {
                        $next[] = [$a, $b];
                        continue;
                    }
                    if ($c['start'] > $a) {
                        $next[] = [$a, (int) $c['start']];
                    }
                    if ($c['end'] < $b) {
                        $next[] = [(int) $c['end'], $b];
                    }
                }
                $segs = $next;
                if (!$segs) {
                    break;
                }
            }
            foreach ($segs as [$a, $b]) {
                $piece = $s;
                $piece['start'] = $a;
                $piece['end'] = $b;
                $out[] = $piece;
            }
        }
        return $out;
    }

    private function ExternalPriceSlotsForRange(int $from, int $to): array
    {
        // Reihenfolge: (eigenes Feld, siehe RealPriceSlotsForRange) > EMS-Verlauf > Tibber > BDEW, je Slot
        $emsSlots = $this->EmsPriceSlotsForRange($from, $to);
        if ($emsSlots) {
            $rest = $this->PriceSlotsMinusCover($this->TibberBdewSlotsForRange($from, $to), $emsSlots);
            $all = array_merge($emsSlots, $rest);
            usort($all, static function ($a, $b) { return $a['start'] <=> $b['start']; });
            return $all;
        }
        return $this->TibberBdewSlotsForRange($from, $to);
    }

    private function TibberBdewSlotsForRange(int $from, int $to): array
    {
        $slots = [];
        $id = function_exists('TIBBERGR_GetPriceCurve') ? $this->TibberInstanceID() : 0;
        if ($id > 0) {
            // try/catch (31.08.2026, Anlass: Tibber-eigener Fatal Error in
            // GetPriceApiToken()) - @ faengt keinen Fatal Error/uncaught
            // Throwable aus der aufgerufenen Funktion selbst ab.
            try {
                $raw = @TIBBERGR_GetPriceCurve($id);
            } catch (\Throwable $e) {
                $raw = null;
            }
            if (is_array($raw)) {
                foreach ($raw as $s) {
                    if (is_array($s) && (int) ($s['end'] ?? 0) > $from && (int) ($s['start'] ?? PHP_INT_MAX) < $to) {
                        $slots[] = $s;
                    }
                }
            }
        }
        $covered = $slots;
        usort($covered, function ($a, $b) { return $a['start'] <=> $b['start']; });
        $cursor = $from;
        foreach ($covered as $s) {
            $sStart = max($from, (int) $s['start']);
            if ($sStart > $cursor) {
                foreach ($this->BdewHistorySlots($cursor, $sStart) as $bs) {
                    $slots[] = $bs;
                }
            }
            $cursor = max($cursor, min($to, (int) $s['end']));
        }
        if ($cursor < $to) {
            foreach ($this->BdewHistorySlots($cursor, $to) as $bs) {
                $slots[] = $bs;
            }
        }
        return $slots;
    }

    /**
     * LETZTER Rueckfallschritt fuer die isolierte Demo (10.09.2026,
     * geloest ueber PriceSlotsForRange() - siehe dort), NUR falls weder
     * eine echte Tibber-Instanz noch die BDEW-Historie genug Slots fuer
     * eine sichtbare Sparkline liefern (die BDEW-Historie allein liefert
     * hoechstens EINEN Slot pro Tag, ein Eintrag gilt bis zum naechsten
     * Quartals-Abruf - module.html zeichnet die Sparkline aber erst ab 2
     * Punkten). Deterministische, typische dynamische Tarifkurve
     * (Nachttal, Morgen-/Abendspitze) statt echter Daten, klar als
     * 'approx' markiert - nutzt automatisch denselben Naeherungs-
     * Hinweistext wie jede andere Naeherung (siehe BuildDetailPayload()).
     * Ankerpreis: letzter echter BDEW-Wert falls vorhanden, sonst ein
     * plausibler Festwert. Deckt einen BELIEBIGEN Zeitraum ab (nicht nur
     * einen einzelnen Tag) - GetPriceSeries() ist ein Verbund-Vertrag
     * (MeterHub-"Kriterienabrechnung"), den auch die Demo-Instanz ueber
     * Wochen/Monate hinweg plausibel bedienen muss, nicht nur die eigene
     * Tages-Sparkline.
     */
    private function demoPriceSlots(int $from, int $to): array
    {
        $anchor = $this->CurrentBdewPrice();
        $base = $anchor !== null ? $anchor['priceCtPerKWh'] : 30.0;
        // Tagesform relativ zum Mittelwert (24 stuendliche Faktoren) - grobe,
        // aber typische Kurvenform eines dynamischen Stromtarifs: Nachttal,
        // Mittags-Solar-Delle, Morgen-/Abendspitze. Fuer JEDEN Kalendertag
        // im angefragten Zeitraum identisch angewendet (DST-Regel: ueber
        // strtotime('+1 day', ...) iteriert, nie mit fester Sekundenzahl).
        $shape = [
            0.85, 0.80, 0.78, 0.78, 0.82, 0.90, 1.05, 1.15,
            1.10, 1.00, 0.92, 0.88, 0.85, 0.88, 0.92, 0.98,
            1.10, 1.22, 1.25, 1.15, 1.05, 0.98, 0.92, 0.88,
        ];
        $slots = [];
        $dayStart = strtotime('today', $from);
        while ($dayStart < $to) {
            for ($h = 0; $h < 24; $h++) {
                $sStart = strtotime("+{$h} hours", $dayStart);
                $sEnd = strtotime('+1 hour', $sStart);
                if ($sEnd <= $from || $sStart >= $to) {
                    continue;
                }
                $slots[] = [
                    'start' => max($from, $sStart),
                    'end' => min($to, $sEnd),
                    'price' => round($base * $shape[$h], 2),
                    'approx' => true,
                ];
            }
            $dayStart = strtotime('+1 day', $dayStart);
        }
        return $slots;
    }

    /**
     * Rekonstruiert Preis-Slots aus der eigenen BDEW-Preishistorie
     * (BdewPriceHistory-Attribut, siehe CheckBdewPrice()): jeder gespeicherte
     * Wert gilt ab seinem Abrufzeitpunkt bis zum naechsten Eintrag (bzw. bis
     * "jetzt" beim letzten) - eine grobe, aber echte Zeitreihe statt eines
     * einzigen flachen Naeherungswerts. [] ohne jeden gespeicherten Wert.
     */
    private function BdewHistorySlots(int $from, int $to): array
    {
        $history = json_decode((string) $this->ReadAttributeString('BdewPriceHistory'), true);
        if (!is_array($history) || count($history) === 0) {
            return [];
        }
        usort($history, function ($a, $b) { return ((int) $a['fetchedAt']) <=> ((int) $b['fetchedAt']); });
        $slots = [];
        $n = count($history);
        for ($i = 0; $i < $n; $i++) {
            $segStart = (int) $history[$i]['fetchedAt'];
            $segEnd = ($i + 1 < $n) ? (int) $history[$i + 1]['fetchedAt'] : time();
            if ($segEnd <= $from || $segStart >= $to) {
                continue;
            }
            $slots[] = [
                'start' => max($from, $segStart),
                'end' => min($to, $segEnd),
                'price' => (float) $history[$i]['priceCtPerKWh'],
                'approx' => true,
                'ageDays' => (int) floor((time() - $segStart) / 86400),
            ];
        }
        return $slots;
    }

    /**
     * Vertrag fuer andere Verbund-Module (31.08.2026, MeterHub-Anfrage):
     * Preis (ct/kWh) zu einem einzelnen Zeitpunkt, echte Tibber-Slots wo
     * verfuegbar, sonst BDEW-Historie. null, wenn fuer diesen Zeitpunkt gar
     * keine Preisquelle vorliegt (kein Wert erfinden).
     */
    public function GetPriceAt(int $Timestamp): ?float
    {
        return $this->PriceAt($this->PriceSlotsForRange($Timestamp, $Timestamp + 1), $Timestamp);
    }

    /**
     * Vertrag fuer andere Verbund-Module (31.08.2026, MeterHub-Anfrage:
     * "Kriterienabrechnung" - Kostenauswertung ueber Zeit fuer eigene
     * Sammelkategorien): Preis-Slots fuer einen beliebigen Zeitraum, damit
     * ein Konsument seine eigene Energie-Zeitreihe damit gewichten kann,
     * ohne BDEW-Abruf/Tibber-Kopplung selbst nachzubauen (Kernprinzip
     * "Bewertung/Datenerhebung nicht doppelt bauen" - hier sind WIR der
     * Anbieter der Preisdaten). Format je Slot: {start, end (Unix-Sekunden),
     * price (ct/kWh), approx (bool - true bei BDEW-Naeherung statt echtem
     * Tibber-Slot), ageDays (nur bei approx)}.
     */
    public function GetPriceSeries(int $From, int $To): array
    {
        return $this->PriceSlotsForRange($From, $To);
    }

    /** Preis (ct/kWh) des Slots, der $ts enthaelt, oder null. */
    private function PriceAt(array $slots, int $ts): ?float
    {
        foreach ($slots as $s) {
            if ($ts >= (int) ($s['start'] ?? 0) && $ts < (int) ($s['end'] ?? 0)) {
                return (float) $s['price'];
            }
        }
        return null;
    }

    /**
     * Kosten (EUR) einer Leistungsreihe ueber den ausgewaehlten Tag, mit
     * dem je Zeitpunkt tatsaechlich gueltigen Slot-Preis gewichtet (nicht
     * nur dem aktuellen Preis - Tibber-Preise schwanken stuendlich). $sign
     * waehlt, welche Vorzeichenhaelfte der Leistung zaehlt: 1 = nur
     * Verbrauch/positive Werte (Wallbox, Waermepumpe), -1 = nur Bezug/
     * negative Werte (Netz, "+"=Einspeisung in unserer Konvention). null,
     * falls fuer keinen Zeitpunkt ein Preis vorlag (z.B. Luecke in der
     * Preiskurve) - dann lieber keine (ggf. falsche) Zahl zeigen.
     */
    private function DayCostEUR(array $powerSeries, array $priceSlots, int $sign): ?float
    {
        if (count($powerSeries) < 2 || count($priceSlots) === 0) {
            return null;
        }
        $intervalHours = ((float) ($powerSeries[1][0] - $powerSeries[0][0])) / 3600000;
        $costCt = 0.0;
        $any = false;
        foreach ($powerSeries as [$tsMs, $w]) {
            $w = (float) $w;
            if (($sign > 0 && $w <= 0) || ($sign < 0 && $w >= 0)) {
                continue;
            }
            $price = $this->PriceAt($priceSlots, intdiv((int) $tsMs, 1000));
            if ($price === null) {
                continue;
            }
            $any = true;
            $kwh = abs($w) * $intervalHours / 1000;
            $costCt += $kwh * $price;
        }
        return $any ? ($costCt / 100) : null;
    }

    private function singleInverterHubCoreID(): int
    {
        $ids = @IPS_GetInstanceListByModuleID(NRGDASH_GUID_INVERTERHUB);
        return $this->pickSingleActiveInstance($ids);
    }

    /**
     * Rekursive Ident-Suche (Muster: NRGDashboardPVMonitor::FindVarByIdent(),
     * 1:1 uebernommen) - IPS_GetObjectIDByIdent findet nur DIREKTE Kinder,
     * InverterHubs Treiber verschieben ihre Variablen aber sofort nach
     * Anlage in fachliche Unterkategorien (z.B. "PV / MPPT").
     */
    private function FindVarByIdent(int $parentID, string $ident): int
    {
        $children = @IPS_GetChildrenIDs($parentID);
        if (!is_array($children)) {
            return 0;
        }
        foreach ($children as $cid) {
            $obj = @IPS_GetObject($cid);
            if (!is_array($obj)) {
                continue;
            }
            if (($obj['ObjectIdent'] ?? '') === $ident) {
                return $cid;
            }
            if ($obj['HasChildren'] ?? false) {
                $found = $this->FindVarByIdent($cid, $ident);
                if ($found > 0) {
                    return $found;
                }
            }
        }
        return 0;
    }

    private function PvfInstanceID(): int
    {
        $explicit = $this->readIntProperty('PvfInstance', 0);
        if ($explicit > 0 && IPS_InstanceExists($explicit)) {
            return $explicit;
        }
        $ids = @IPS_GetInstanceListByModuleID(NRGDASH_GUID_PVPROGNOSE);
        return $this->pickSingleActiveInstance($ids);
    }

    /**
     * Generatorparameter der PV-Prognose (Muster: InverterHubMonitor::
     * PvfModel(), reduziert auf das, was die Diagnose braucht: Gesamt-kWp +
     * Performance-Ratio - keine Temperaturkorrektur, die betrifft nur die
     * Erwartungskurve im Monitor-Tab, nicht diese Schwellenbewertung).
     */
    private function PvfModel(): ?array
    {
        $id = $this->PvfInstanceID();
        if ($id <= 0 || !function_exists('PVF_GetGenerators')) {
            return null;
        }
        $r = @PVF_GetGenerators($id);
        if (!is_array($r) || !isset($r['generators']) || !is_array($r['generators'])) {
            return null;
        }
        $pr = (float) ($r['pr'] ?? 0);
        if ($pr <= 0.0) {
            $pr = 0.85;
        }
        $total = 0.0;
        foreach ($r['generators'] as $g) {
            $total += (float) ($g['kwp'] ?? 0);
        }
        if ($total <= 0.0) {
            return null;
        }
        return ['pr' => $pr, 'totalKwp' => $total];
    }

    /**
     * InverterHub folgt NICHT dem MHUB_GetFunctions-Listenmuster: IHUB_GetFunctions
     * liefert pro physischer Instanz ein OBJEKT (contractVersion/instanceID/
     * manufacturer/measured/pvPowerID/acPowerID/batPowerID/gridPowerID/socID/...),
     * keine Liste von {function,label,powerID}-Einträgen (siehe InverterHub/
     * CLAUDE.md, Abschnitt Vertragsversionierung). Ein anfänglicher Versuch, das
     * über discoverListContract() mit den anderen Hubs zu behandeln, hat PV/
     * Batterie/Netz stillschweigend verworfen (kein 'function'-Feld vorhanden) -
     * deshalb eine eigene Uebersetzung: jede vorhandene *PowerID wird zu einem
     * eigenen Geräte-Eintrag (pv/battery/grid), analog zu einer Zuordnung bei
     * MeterHub. Batterie bekommt zusätzlich socID fürs Ladestands-Icon.
     */
    /**
     * Meldet sichtbar (Log), wenn ein installiertes Partnermodul ZWAR
     * Instanzen hat, aber keinen einzigen auswertbaren Geraete-Eintrag
     * geliefert hat. Zwei legitime Ursachen, deshalb bewusst neutral
     * formuliert statt vorschnell "Fehler" zu behaupten: (1) die Instanzen
     * sind schlicht noch nicht konfiguriert (z.B. MeterHub ohne
     * Funktionszuordnung - live beobachteter Normalfall, kein Bug), oder
     * (2) der Datenvertrag hat sich in Form/Feldern geaendert (unser
     * eigener discoverInverterHub-Fehler vom 27.07.2026 waere so sofort im
     * Log aufgefallen, statt erst durch eine manuelle Live-Pruefung). Kein
     * Fehler, wenn schlicht keine Instanz installiert ist - das ist der
     * normale, unterstuetzte Fall.
     */
    private function checkSourceCoverage(string $label, string $moduleGUID, int $foundCount): void
    {
        $instanceCount = count(IPS_GetInstanceListByModuleID($moduleGUID));
        // Partner laedt gerade neu (ready:false) - kein Hinweis, das ist kein
        // Konfigurations- oder Vertragsproblem.
        // Nur Dubletten gefunden (duplicateOf) ist ebenfalls gewollt, kein Hinweis.
        $dups = $this->duplicatesSkipped;
        $this->duplicatesSkipped = 0;
        if ($instanceCount > 0 && $foundCount === 0 && !$this->partnerNotReady && $dups === 0) {
            $this->LogMessage(
                NRGDASH_Text::t(
                    'ℹ️ %s is installed (%d instance(s)), but supplies no evaluable devices - either no function assignment is configured there yet, or the data contract has changed.',
                    $label,
                    $instanceCount
                ),
                KL_WARNING
            );
        }
    }

    private function discoverInverterHub(): array
    {
        $results = [];
        if (!function_exists('IHUB_GetFunctions')) {
            return $results;
        }
        foreach (IPS_GetInstanceListByModuleID(NRGDASH_GUID_INVERTERHUB) as $id) {
            $data = IHUB_GetFunctions($id);
            if (!is_array($data)) {
                continue;
            }
            $measured = $data['measured'] ?? true;
            // Feste Node-Labels wie in InverterHubTile (NODE_DEFS_LEAD/TAIL:
            // 'Solar'/'Batterie'/'Netz') - NICHT der Instanzname. Vorheriger
            // Fehler: IPS_GetName($id) fuer alle drei verwendet, wodurch jeder
            // Knoten denselben Instanznamen ("InverterHub WR1 (GoodWe)") trug
            // statt seiner Rolle.
            //
            // Workaround vom 27.07.2026 wieder ENTFERNT (nicht nur zurueckgesetzt -
            // siehe Git-Historie fuer den Code): InverterHub hat den eigentlichen
            // Bug gefunden (Commit 96349f1) - MeterInvert wird bereits beim
            // SCHREIBEN von gridPowerID angewendet (kanonisch, wie urspruenglich
            // zugesichert); ihre eigene Kachel hatte einen Doppel-Invert-Bug
            // (Property zusaetzlich beim Lesen nochmal angewendet), der sich
            // durch die zweite Inversion "zufaellig" richtig anfuehlte. Unser
            // MeterInvert-Workaround haette auf dem jetzt korrigierten Stand
            // GENAU DENSELBEN Doppel-Invert-Fehler bei uns reproduziert - eine
            // zweite Korrektur auf einem bereits korrigierten Wert. Bleibt eine
            // Diskrepanz an Dietmars konkreter Instanz (#52838): dort steht
            // MeterInvert laut InverterHub inhaltlich falsch (Konfigurationsfehler,
            // kein Vertragsbruch) - das faellt in deren Zustaendigkeit, nicht
            // unsere; wir lesen gridPowerID ab jetzt wieder unveraendert.
            $map = [
                'pv'      => [NRGDASH_Text::t('Solar'),    $data['pvPowerID']   ?? 0],
                'battery' => [NRGDASH_Text::t('Battery'), $data['batPowerID']  ?? 0],
                'grid'    => [NRGDASH_Text::t('Grid'),     $data['gridPowerID'] ?? 0],
                // InverterHub-Vertrag 1.4 (19.10.2026, Solis house_load_total = Netz- + Backup-Last): gemessener
                // Gesamtverbrauch, hat Vorrang vor der Bilanz Solar - Netz + Batterie. 0/fehlend bei anderen Treibern.
                'house'   => [NRGDASH_Text::t('House'),     $data['houseLoadID'] ?? 0],
            ];
            foreach ($map as $function => [$label, $powerID]) {
                if (!$powerID) {
                    continue;
                }
                $entry = [
                    'function' => $function,
                    'label'    => $label,
                    'powerID'  => $powerID,
                    'measured' => $measured,
                ];
                if ($function === 'battery' && !empty($data['socID'])) {
                    $entry['socID'] = $data['socID'];
                }
                // Batterie-Block-Details (InverterHub-Vertrag 1.1, 28.08.2026) -
                // fuer die Krisen-/Notfall-Kennzahl "Restlaufzeit bei
                // Stromausfall" (siehe BuildDetailPayload()) sowie generisch
                // ueber DetailValues() als Temperatur/SOC/SOH je Block. Additiv
                // pruefen, aeltere InverterHub-Versionen liefern diese Felder
                // schlicht nicht mit (kein Fehler, nur fehlende Werte).
                if ($function === 'battery') {
                    if (!empty($data['batteryTempIDs'])) {
                        $entry['batteryTempIDs'] = $data['batteryTempIDs'];
                    }
                    if (!empty($data['batterySocIDs'])) {
                        $entry['batterySocIDs'] = $data['batterySocIDs'];
                    }
                    if (!empty($data['batterySohIDs'])) {
                        $entry['batterySohIDs'] = $data['batterySohIDs'];
                    }
                    if (!empty($data['batteryCapacityID'])) {
                        $entry['batteryCapacityID'] = $data['batteryCapacityID'];
                    }
                }
                // MPPT-Strangdetails (InverterHub-Vertrag 1.2, 28.08.2026) -
                // fuer die Stromwerte-Tabelle je Strang auf der Solar-
                // Detailseite (DetailValues() gruppiert *IDs-Arrays generisch
                // per Index zu einer Tabelle, siehe detail.html splitGroups()).
                if ($function === 'pv') {
                    if (!empty($data['mpptPowerIDs'])) {
                        $entry['mpptPowerIDs'] = $data['mpptPowerIDs'];
                    }
                    if (!empty($data['mpptCurrentIDs'])) {
                        $entry['mpptCurrentIDs'] = $data['mpptCurrentIDs'];
                    }
                    if (!empty($data['mpptVoltageIDs'])) {
                        $entry['mpptVoltageIDs'] = $data['mpptVoltageIDs'];
                    }
                }
                $results[] = $this->normalizeEntry($entry, 'inverterhub', $id);
            }
        }
        return $results;
    }

    /**
     * IHUBTILE_GetConsumers($id) (InverterHubTile, ab Commit 0f09445) liefert
     * die gemischte Verbraucherliste, die deren eigene Kachel rendert: manuell
     * in der Consumers-Property eingetragene Geraete + MeterHub + HeishaMon,
     * bereits auf ein Consumer-Type-Schluesselvokabular normalisiert
     * ('type' entspricht 1:1 unseren CONSUMER_TYPES-Schluesseln in
     * module.html, keine weitere Uebersetzung noetig). Feldname der
     * Variablen-ID ist bewusst 'id', nicht 'powerID' - hier auf unser
     * Schema uebersetzt.
     */
    private function discoverInverterHubTileConsumers(): array
    {
        $results = [];
        if (!function_exists('IHUBTILE_GetConsumers')) {
            return $results;
        }
        foreach (IPS_GetInstanceListByModuleID(NRGDASH_GUID_INVERTERHUBTILE) as $id) {
            // Verteidigung in der Tiefe (27.07.2026): IHUBTILE_GetConsumers()
            // hat zwischenzeitlich live die Signatur gewechselt (2 statt 1
            // Parameter verlangt) und liess Discover() dadurch komplett mit
            // einem Fatal Error abbrechen - function_exists() allein schuetzt
            // NICHT vor einer falschen Parameterzahl. Try/catch begrenzt den
            // Schaden auf diese eine Quelle, statt die gesamte Discovery zu
            // verlieren (Verbund-Grundregel: kein Modul setzt ein anderes
            // ungeprueft voraus).
            try {
                $entries = IHUBTILE_GetConsumers($id);
            } catch (\Throwable $e) {
                $this->LogMessage(
                    NRGDASH_Text::t('⚠️ IHUBTILE_GetConsumers($id) failed (%s) - the consumer list of InverterHubTile is skipped.', $e->getMessage()),
                    KL_WARNING
                );
                continue;
            }
            if (!is_array($entries)) {
                continue;
            }
            foreach ($entries as $entry) {
                if (!is_array($entry) || empty($entry['type']) || empty($entry['id'])) {
                    continue;
                }
                $results[] = $this->normalizeEntry([
                    'function' => $entry['type'],
                    'label'    => $entry['label'] ?? $entry['type'],
                    'powerID'  => $entry['id'],
                    'measured' => true,
                ], 'inverterhubtile', $id);
            }
        }
        return $results;
    }

    /**
     * IHUBTILE_GetHouseLoad($id) (InverterHubTile, ab Commit cf33250):
     * liefert houseLoadID > 0, wenn die Kachel einen ECHTEN Hauslast-Zaehler
     * bevorzugt (eigene Prioritaetskette: HouseLoadID-Property > Quell-
     * instanz HouseLoadMeterID/ManualHouseID > MeterHub-Kernwert), sonst 0
     * (dann rechnet auch InverterHubTile selbst nur die Bilanz). Nur bei
     * houseLoadID > 0 ein 'house'-Geraet einhaengen - module.html bevorzugt
     * ein vorhandenes 'house'-Geraet ohnehin schon vor der eigenen
     * pv-grid+bat-Naeherung (siehe handleMessage()).
     */
    private function discoverInverterHubTileHouseLoad(): array
    {
        $results = [];
        if (!function_exists('IHUBTILE_GetHouseLoad')) {
            return $results;
        }
        foreach (IPS_GetInstanceListByModuleID(NRGDASH_GUID_INVERTERHUBTILE) as $id) {
            try {
                $data = IHUBTILE_GetHouseLoad($id);
            } catch (\Throwable $e) {
                $this->LogMessage(
                    NRGDASH_Text::t('⚠️ IHUBTILE_GetHouseLoad($id) failed (%s) - the real house load source is skipped, the approximation (pv-grid+bat) applies instead.', $e->getMessage()),
                    KL_WARNING
                );
                continue;
            }
            if (!is_array($data) || empty($data['houseLoadID'])) {
                continue;
            }
            $results[] = $this->normalizeEntry([
                'function' => 'house',
                'label'    => NRGDASH_Text::t('House'),
                'powerID'  => $data['houseLoadID'],
                'measured' => true,
            ], 'inverterhubtile', $id);
        }
        return $results;
    }

    /**
     * Manuelle Kernwerte (Muster: InverterHubTile "Manuelle Datenpunkte") -
     * fuer Haushalte ganz ohne InverterHub-Instanz. Jedes Feld ist optional;
     * nur belegte IDs werden zu einem Geraet. Invert-Schalter analog
     * InverterHubTile: Netz +=Einspeisung/-=Bezug, Batterie +=Entladen/
     * -=Laden - stimmt die Richtung nicht, hier umschalten.
     *
     * Bewusst NICHT uebernommen (Umfang begrenzt fuer diese Runde): die
     * Einheit-Auswahl (Automatisch/W/kW/MW) je Feld - Werte werden bei uns
     * unveraendert in der gelieferten Einheit (Watt) erwartet. Bei Bedarf
     * nachruestbar, sobald es einen konkreten Anwendungsfall gibt.
     */
    private function discoverManualCore(): array
    {
        $results = [];
        $pv = $this->readIntProperty('ManualPvID', 0);
        if ($pv > 0 && @IPS_VariableExists($pv)) {
            $results[] = $this->normalizeEntry([
                'function' => 'pv', 'label' => NRGDASH_Text::t('Solar'), 'powerID' => $pv, 'measured' => true,
            ], 'manual', 0);
        }
        $grid = $this->readIntProperty('ManualGridID', 0);
        // Nur echte Variablen zaehlen (Hinweis MeterHub/hbraun 18.11.2026: ID 1 nach Leeren des Feldes erzeugte einen grauen Geister-Netzkreis)
        if ($grid > 0 && @IPS_VariableExists($grid)) {
            $entry = [
                'function' => 'grid', 'label' => NRGDASH_Text::t('Grid'), 'powerID' => $grid, 'measured' => true,
                'invert'   => $this->readBoolProperty('ManualGridInvert'),
            ];
            $results[] = $this->normalizeEntry($entry, 'manual', 0);
        }
        $bat = $this->readIntProperty('ManualBatID', 0);
        if ($bat > 0 && @IPS_VariableExists($bat)) {
            $entry = [
                'function' => 'battery', 'label' => NRGDASH_Text::t('Battery'), 'powerID' => $bat, 'measured' => true,
                'invert'   => $this->readBoolProperty('ManualBatInvert'),
            ];
            $soc = $this->readIntProperty('ManualSocID', 0);
            if ($soc > 0 && @IPS_VariableExists($soc)) {
                $entry['socID'] = $soc;
            }
            $results[] = $this->normalizeEntry($entry, 'manual', 0);
        }
        $house = $this->readIntProperty('ManualHouseID', 0);
        // Nur eine echte Variable zaehlt (22.10.2026, Forum AKL: eine ungueltige ID 1 liess "Haus" dauerhaft auf 0 W stehen und ersetzte die Berechnung)
        if ($house > 0 && @IPS_VariableExists($house)) {
            $results[] = $this->normalizeEntry([
                'function' => 'house', 'label' => NRGDASH_Text::t('House'), 'powerID' => $house, 'measured' => true,
            ], 'manual', 0);
        }
        return $results;
    }

    /**
     * Frei editierbare Verbraucherliste (Muster: InverterHubTile "Weitere
     * Verbraucher") - unabhaengig von jedem Hub-Modul, weil nicht jeder
     * Haushalt dieselben Geraete hat (Dietmar, 27.07.2026). Jede Zeile:
     * Type (Schluessel aus CONSUMER_TYPES in module.html), Name, VariableID,
     * optional PlugID/PlugOp/PlugVal fuer den "eingesteckt"-Sonderfall
     * (siehe resolvePluggedCondition()).
     */
    private function discoverManualConsumers(): array
    {
        $results = [];
        $rows = json_decode($this->readStringProperty('Consumers', '[]'), true);
        if (!is_array($rows)) {
            return $results;
        }
        foreach ($rows as $row) {
            if (!is_array($row) || empty($row['Type']) || empty($row['VariableID'])) {
                continue;
            }
            $entry = [
                'function' => $row['Type'],
                'label'    => $row['Name'] ?? $row['Type'],
                'powerID'  => (int) $row['VariableID'],
                'measured' => true,
            ];
            // Einheit der Leistungs-Variable (26.09.2026, Forum-Fund somm:
            // "kommt die Leistung in kW (Wallbox), Dashboard zeigt aber W") -
            // Kernprinzip 1 verbietet manuell verknuepfte IDs, nicht aber eine
            // manuell angegebene Einheit fuer eine SOLCHE ID: bei frei
            // gewaehlten Verbrauchern kennt das Modul das Herkunftsprofil der
            // Variable nicht (anders als bei den Hub-Vertraegen, die immer
            // Watt liefern) - eine Rateloesung ueber das IPS-Variablenprofil
            // waere bei generischen/eigenen Profilen unzuverlaessig. resolve-
            // PowerValue() (und die Archiv-Lesungen GetYesterdayValue/
            // GetPeakTodayW an den jeweiligen Aufrufstellen) wenden den
            // Faktor an, Vorgabe "W" aendert nichts am bisherigen Verhalten.
            if ((string) ($row['Unit'] ?? 'W') === 'kW') {
                $entry['powerScale'] = 1000.0;
            }
            if (!empty($row['PlugID'])) {
                $entry['plugStateID'] = (int) $row['PlugID'];
                $entry['plugOp']      = $row['PlugOp']  ?? 'truthy';
                $entry['plugVal']     = $row['PlugVal'] ?? '';
            }
            // Optionales SocID (kein eigenes Formularfeld, JSON-Zeile reicht -
            // z.B. fuer eine manuell eingetragene Wallbox mit Fahrzeug ohne
            // eigenes Partnermodul): buildPayload() loest 'soc' daraus auf,
            // exakt wie bei automatisch erkannten Geraeten (Zeile 1038).
            if (!empty($row['SocID'])) {
                $entry['socID'] = (int) $row['SocID'];
            }
            // Beliebige weitere *ID-/*IDs-Felder generisch durchreichen
            // (03.09.2026, Dietmar: "es fehlen Werte, Werte und nochmals
            // Werte") - DetailValues() zeigt ohnehin JEDES *ID-/*IDs-Feld
            // automatisch in der "Aktuelle Werte"-Tabelle an (type-neutral,
            // Kernprinzip 2), das gilt jetzt auch fuer manuell eingetragene
            // Verbraucher, nicht nur fuer Hub-Vertraege. Feldname direkt wie
            // vom Aufrufer (JSON-Zeile) vorgegeben uebernehmen, z.B.
            // "chargeEnableID"/"currentLimitID" fuer eine Demo-Wallbox mit
            // funktionierenden Steuer-Buttons, oder "vinID"/"rangeKmID" fuer
            // zusaetzliche Fahrzeug-Kennwerte. Bereits behandelte Felder
            // (Type/Name/VariableID/PlugID/PlugOp/PlugVal/SocID) ausnehmen.
            $handled = ['Type', 'Name', 'VariableID', 'Unit', 'PlugID', 'PlugOp', 'PlugVal', 'SocID'];
            foreach ($row as $field => $val) {
                if (in_array($field, $handled, true)) {
                    continue;
                }
                if (preg_match('/IDs$/', $field) && is_array($val)) {
                    $entry[$field] = array_map('intval', $val);
                } elseif (preg_match('/ID$/', $field) && is_numeric($val)) {
                    $entry[$field] = (int) $val;
                }
            }
            // Verschachtelte Mitglieder (03.09.2026, Aufschachteln): eine manuell
            // eingetragene Zeile darf ein 'Members'-Array tragen (gleiche
            // Feldnamen wie eine Zeile: Type/Name/VariableID/Factor/..., beliebig
            // tief). Gedacht fuer Haushalte ohne MeterHub UND fuer die
            // Vorstellungs-Instanz - die echte Hierarchie kommt sonst aus
            // MeterHubVirtual (Vertrag 1.3 'members'), siehe attachMembers().
            if (!empty($row['Members']) && is_array($row['Members'])) {
                $entry['members'] = $this->normalizeManualMembers($row['Members']);
            }
            $results[] = $this->normalizeEntry($entry, 'manual', 0);
        }
        return $results;
    }

    /**
     * Gemeinsamer Pfad für alle Partner, die dem MHUB_GetFunctions-Muster
     * folgen (Liste von Einträgen mit function/label/powerID/...): Instanzen
     * suchen, Vertrag abrufen, jeden Eintrag um Quelle und Kategorie
     * ergänzen. Ohne installiertes Partnermodul bleibt die Liste leer -
     * Verbund-Grundregel, kein Modul setzt ein anderes voraus.
     */
    // Ein Partner meldete waehrend dieses Discover()-Laufs "ready: false"
    // (MeterHub ab 0.27.10: Instanz laedt gerade neu) - dann gilt der Fund
    // als unvollstaendig, siehe Leer-Discover-Schutz in Discover().
    private bool $partnerNotReady = false;
    // Als Dublette markierte Eintraege (duplicateOf) im laufenden Discover()
    private int $duplicatesSkipped = 0;

    /**
     * Wallboxen anderer Autoren (Fremdanbindung, SUITE.md "Fremdanbindung"; 0.14.1): allgemeine Vertragssuche (libs/ForeignDiscovery.php),
     * Eintraege mit Vertragstyp 'charger'. Doppel ueber deviceSerial (gegen schon gefundene Geraete) und duplicateOf. Nur Lesesicht:
     * Leistung und Status in der Kachel, keine Steuerung.
     */
    private function discoverForeignChargers(array $known): array
    {
        $serials = [];
        foreach ($known as $k) {
            $sn = trim((string) ($k['deviceSerial'] ?? ''));
            if ($sn !== '') {
                $serials[$sn] = true;
            }
        }
        $out = [];
        foreach ($this->discoverForeignByType('charger') as $e) {
            if ((int) ($e['powerID'] ?? 0) <= 0 || !empty($e['duplicateOf'])) {
                continue;
            }
            $sn = trim((string) ($e['deviceSerial'] ?? ''));
            if ($sn !== '' && isset($serials[$sn])) {
                continue; // dasselbe Geraet kommt schon ueber einen eigenen Weg
            }
            if ($sn !== '') {
                $serials[$sn] = true;
            }
            $id = (int) $e['_instanceID'];
            unset($e['_instanceID']);
            $e['function'] = (string) ($e['function'] ?? 'charger');
            $e['extPrefix'] = (string) $e['_extPrefix'];
            $out[] = $this->normalizeEntry($e, (string) $e['source'], $id);
        }
        return $out;
    }

    /**
     * Waermepumpen anderer Autoren (0.14.2, z. B. WPISM8): wie bei den Wallboxen, Eintraege mit Vertragstyp 'heatpump' (nie die ganze Liste:
     * eine Liste kann auch ventilation-Eintraege tragen). Eine Waermepumpe, deren Leistungsvariable schon im Bestand ist, wird nicht doppelt
     * gezeigt (Durchreichen ueber HeishaMon/managedBy). Nur Anzeige.
     */
    private function discoverForeignHeatpumps(array $known): array
    {
        $have = [];
        $serials = [];
        foreach ($known as $k) {
            if (($k['function'] ?? '') === 'heatpump' && (int) ($k['powerID'] ?? 0) > 0) {
                $have[(int) $k['powerID']] = true;
            }
            $sn = trim((string) ($k['deviceSerial'] ?? ''));
            if ($sn !== '') {
                $serials[$sn] = true;
            }
        }
        $out = [];
        foreach ($this->discoverForeignByType('heatpump') as $e) {
            $id = (int) $e['_instanceID'];
            if (!isset($e['function']) && isset($e['Type'])) {
                $e = $this->translateBaseEntry($e, $id);
            }
            $pid = (int) ($e['powerID'] ?? 0);
            if ($pid <= 0 || isset($have[$pid]) || !empty($e['duplicateOf'])) {
                continue;
            }
            $sn = trim((string) ($e['deviceSerial'] ?? ''));
            if ($sn !== '' && isset($serials[$sn])) {
                continue;
            }
            if ($sn !== '') {
                $serials[$sn] = true;
            }
            $have[$pid] = true;
            $e['function'] = 'heatpump';
            $e['extPrefix'] = (string) $e['_extPrefix'];
            unset($e['_instanceID']);
            $out[] = $this->normalizeEntry($e, (string) $e['source'], $id);
        }
        return $out;
    }

    private function discoverListContract(string $moduleGUID, string $function, string $source): array
    {
        $results = [];
        if (!function_exists($function)) {
            return $results;
        }
        foreach (IPS_GetInstanceListByModuleID($moduleGUID) as $id) {
            $entries = call_user_func($function, $id);
            if (is_string($entries)) {
                $entries = json_decode($entries, true);
            }
            if (is_array($entries) && ($entries['ready'] ?? true) === false) {
                $this->partnerNotReady = true;
                continue;
            }
            // Real gefundener Bug (27.07.2026): MHUB_GetFunctions() ist als
            // `: string` deklariert und liefert ein JSON-kodiertes Array,
            // waehrend z.B. CHUB_GetFunctions() `: array` direkt zurueckgibt.
            // Der reine is_array()-Check hat dadurch JEDES MeterHub-Ergebnis
            // stillschweigend verworfen - 5 echte Zaehler (4x Shelly Pro 3EM,
            // 1x Siemens PAC2200) fielen komplett aus der Discovery, obwohl
            // der Vertragsaufruf selbst einwandfrei funktionierte.
            if (is_string($entries)) {
                $entries = json_decode($entries, true);
            }
            if (!is_array($entries)) {
                continue;
            }
            // Zweiter Struktur-Unterschied, direkt danach live entdeckt:
            // MHUB_GetFunctions ist ein OBJEKT-Vertrag (Instanz-Metadaten wie
            // 'meter'/'measureMode' plus ein 'assignments'-Array mit den
            // eigentlichen Eintraegen), waehrend z.B. CHUB_GetFunctions eine
            // FLACHE Liste direkt zurueckgibt. Ein reiner is_array()-Check
            // reicht nicht - ohne diesen Zweig waeren alle 'meter'/'measureMode'-
            // Metadatenfelder faelschlich als Eintraege durchgereicht worden
            // (und htten kein 'function'-Feld, wie unten geprueft).
            if (isset($entries['assignments']) && is_array($entries['assignments'])) {
                $entries = $entries['assignments'];
            }
            foreach ($entries as $entry) {
                // Basisform (Type/Caption/PowerID/EnergyID/Measured) ohne
                // function, z. B. WPHub, WPBsbLan: Basisfelder uebersetzen,
                // statt vom Quellmodul eine Zweitform zu verlangen.
                if (is_array($entry) && !isset($entry['function']) && isset($entry['Type'])) {
                    $entry = $this->translateBaseEntry($entry, $id);
                }
                if (!is_array($entry) || !isset($entry['function'])) {
                    continue;
                }
                // Dublette (CHUB/OHUB contractVersion 1.4, 13.09.2026): der
                // Nutzer hat am Quellmodul markiert, dass dieser Ladepunkt
                // dasselbe Geraet ist wie ein anderer, gezaehlter Eintrag -
                // weder Knoten noch Mitglied noch Sitzung, kein Raten.
                if (!empty($entry['duplicateOf'])) {
                    $this->duplicatesSkipped++;
                    continue;
                }
                $results[] = $this->normalizeEntry($entry, $source, $id);
            }
        }
        return $results;
    }

    /**
     * Uebersetzt die Basisform eines Eintrags (Type/Caption/PowerID/
     * EnergyID/Measured) in function/label/powerID/energyImportID/measured;
     * alle uebrigen Felder bleiben erhalten.
     */
    private function translateBaseEntry(array $e, int $instanceID): array
    {
        $e['function']       = (string) $e['Type'];
        $e['label']          = $e['Caption'] ?? IPS_GetName($instanceID);
        $e['powerID']        = $e['powerID'] ?? ($e['PowerID'] ?? 0);
        $e['energyImportID'] = $e['energyImportID'] ?? ($e['EnergyID'] ?? 0);
        $e['measured']       = $e['measured'] ?? ($e['Measured'] ?? true);
        return $e;
    }

    /**
     * HeishaMon weicht bewusst vom function/label-Vokabular ab
     * (Type/Caption/PowerID/EnergyID/Measured, vor der Verbund-Konvention
     * veröffentlicht - ein publizierter Vertrag wird nicht umbenannt). Die
     * Uebersetzung liegt auf der Konsumentenseite, hier.
     */
    private function discoverHeishaMon(): array
    {
        $results = [];
        if (!function_exists('HEISHA_GetFunctions')) {
            return $results;
        }
        foreach (IPS_GetInstanceListByModuleID(NRGDASH_GUID_HEISHAMON) as $id) {
            $entries = HEISHA_GetFunctions($id);
            if (!is_array($entries)) {
                continue;
            }
            foreach ($entries as $entry) {
                if (!is_array($entry) || !isset($entry['Type'])) {
                    continue;
                }
                $results[] = $this->normalizeEntry([
                    'function'       => $entry['Type'],
                    'label'          => $entry['Caption'] ?? IPS_GetName($id),
                    'powerID'        => $entry['PowerID'] ?? 0,
                    'energyImportID' => $entry['EnergyID'] ?? 0,
                    'measured'       => $entry['Measured'] ?? true,
                ], 'heishamon', $id);
            }
        }
        return $results;
    }

    /**
     * Tessie liefert ein Objekt-Vertrag (kein GetFunctions), daher eigene
     * Uebersetzung: ein Fahrzeug wird als Gerät vom Typ 'vehicle' geführt.
     */
    private function discoverTessie(): array
    {
        $results = [];
        if (!function_exists('TESSIE_GetVehicleState')) {
            return $results;
        }
        foreach (IPS_GetInstanceListByModuleID(NRGDASH_GUID_TESSIE) as $id) {
            $state = TESSIE_GetVehicleState($id);
            if (!is_array($state)) {
                continue;
            }
            $results[] = $this->normalizeEntry([
                'function' => 'vehicle',
                'label'    => IPS_GetName($id),
                'socID'    => $state['socID'] ?? 0,
            ], 'tessie', $id);
        }
        return $results;
    }

    /**
     * Ein Eintrag im gemeinsamen Geräte-Schema der Kachel: function/label
     * wie im Verbund üblich, dazu Herkunft (Quellmodul) und instanceID
     * (welche Partnerinstanz das geliefert hat - für Nachverfolgung bei
     * mehreren gleichartigen Instanzen) sowie die vorläufige Kategorie
     * für die Anordnung in Phase 2.
     */
    private function normalizeEntry(array $entry, string $source, int $instanceID): array
    {
        $entry['source'] = $source;
        // Bevorzugt die vom Vertrag selbst gelieferte instanceID (Fall
        // OCPPHub, 30.08.2026: der Splitter sammelt ueber OHUB_GetFunctions()
        // die Eintraege ALLER eigenen Ladepunkt-Kinder ein - die Splitter-ID
        // selbst waere fuer Steuerungsaufrufe wie OHUBL_ManualStart() falsch,
        // jeder Eintrag braucht seine EIGENE Instanz-ID). Faellt sonst wie
        // bisher auf die Instanz zurueck, auf der die Vertragsfunktion
        // aufgerufen wurde (1:1-Faelle wie ChargerHub/MeterHub).
        $entry['instanceID'] = $entry['instanceID'] ?? $instanceID;
        $entry['category']   = $this->functionCategory((string) $entry['function']);
        // Netz-Vorzeichen (Dietmar, 12.09.2026, Fund der MeterHub-Sitzung):
        // die Kachel liest Netzleistung als "+ = Einspeisung", MeterHub zaehlt
        // modulweit "+ = Bezug" (MeterHub/CLAUDE.md, Kopplungs-Invariante 2 -
        // das PV-Monitoring rechnet via GridPowerSign() laengst um, die Kachel
        // bisher nicht). Beim PAC2200 fiel das nicht auf, weil dessen
        // "PowerInvert" ihn gegen die MeterHub-Konvention drehte; jeder andere
        // Nutzer sah Bezug/Einspeisung vertauscht. Gilt fuer den eigenen
        // powerID dieses Eintrags; eine Ersatzquelle traegt ihr eigenes
        // Vorzeichen (fallbackPowerSign, siehe mergeRedundantSources()).
        // Manuelles Netz mit "Netz invertieren" (Forum InverterHub 144121, Beitrag 283):
        // das Vorzeichen muss auch in die Archiv-Auswertungen (Import/Einspeisung,
        // Autarkie) - dort wirkt nur powerSign, nicht der Live-Invert.
        $entry['powerSign'] = ($source === 'meterhub' && ($entry['function'] ?? '') === 'grid') ? -1 : 1;
        if ($source === 'manual' && ($entry['function'] ?? '') === 'grid' && !empty($entry['invert'])) {
            $entry['powerSign'] = -1;
        }
        return $entry;
    }

    /**
     * Ordnet einen function-Wert des Verbund-Vokabulars einer der vier
     * Anzeigekategorien zu (Erzeugung -> Speicher -> Verteilung ->
     * Verbraucher, siehe SUITE.md-Formular-Konvention). Unbekannte Werte
     * fallen auf 'verbraucher' zurück, statt zu verschwinden - lieber
     * falsch einsortiert als unsichtbar.
     */
    private function functionCategory(string $function): string
    {
        $map = [
            'pv'      => 'erzeugung',
            'battery' => 'speicher',
            'grid'    => 'verteilung',
            'house'   => 'verbraucher',
            'charger' => 'verbraucher',
            'heatpump' => 'verbraucher',
            'vehicle'  => 'verbraucher',
        ];
        if (isset($map[$function])) {
            return $map[$function];
        }
        // Wallbox-Kanäle aus MeterHub (wallbox1..5) und ähnlich
        // präfixierte Verbraucherkanäle fallen ebenfalls auf Verbraucher.
        return 'verbraucher';
    }

    // ------------------------------------------------------------------
    // Geraete-Detailansicht (Klick auf einen Knoten, 28.08.2026)
    // ------------------------------------------------------------------

    /**
     * Findet ein Geraet ueber seinen discovery-stabilen deviceKey() -
     * derselbe Schluessel, den buildPayload() als detailKey mitgibt.
     */
    /* ==================================================================
     * Aufschachteln (03.09.2026, Dietmar): Sammelknoten (virtuelle Zaehler
     * mit Unterzaehlern) lassen sich in der Kachel per Klick in die naechste
     * Ebene oeffnen. Zwei Quellen, EINE Normalform je Mitglied:
     *   ['key','label','function','factor','powerID','energyImportID',
     *    'energyExportID','instanceID','hasMembers']
     * - MeterHubVirtual, Vertrag 1.3: 'members' je Zuordnung (Ebene 1) und
     *   auf INSTANZEBENE (jede weitere Ebene - Zwischenknoten einer
     *   Verkettung haben typischerweise keine Dashboard-Funktion, dort ist
     *   'assignments' leer; MeterHub-Hinweis 03.09.2026).
     * - Manuelle Verbraucher: verschachteltes 'Members' in der Zeile.
     * Rekursion: ist der Parent einer Mitglieds-powerID selbst eine
     * MeterHubVirtual-Instanz, liefert deren GetFunctions() die naechste
     * Ebene - MeterHub selbst gibt nur die eigene Ebene aus (abgestimmt).
     * Mitglieds-Schluessel = <Geraete-Key>'>'<Index>['>'<Index>...] - damit
     * FindDeviceByKey() ein Mitglied jeder Tiefe als synthetisches Geraet
     * aufloesen kann (Detailseite ueber dieselbe DetailValues()-Mechanik).
     * ================================================================== */

    private const MEMBER_MAX_DEPTH = 6;

    /** Normalisiert die Mitglieder eines Top-Level-Geraets (nur EINE Ebene). */
    private function attachMembers(array $d): array
    {
        $raw = $d['members'] ?? null;
        if (!is_array($raw) || count($raw) === 0) {
            // MHUBV-Eintrag ohne eigene Zuordnungs-Mitglieder (z.B. aeltere
            // Vertragsversion) - Instanz-Feld als Rueckfall versuchen.
            $inst = (int) ($d['instanceID'] ?? 0);
            if (($d['source'] ?? '') === 'meterhub' && $inst > 0 && $this->isMhubvInstance($inst)) {
                $raw = $this->mhubvMembersOf($inst);
            }
        }
        if (!is_array($raw) || count($raw) === 0) {
            unset($d['members']);
            $d['hasMembers'] = false;
            $d['memberCount'] = 0;
            return $d;
        }
        $d['members'] = $this->normalizeMemberList($raw, $this->deviceKey($d), (string) ($d['function'] ?? 'other'), 1);
        $d['hasMembers'] = count($d['members']) > 0;
        $d['memberCount'] = count($d['members']);
        return $d;
    }

    /**
     * Ebene-1-Bereinigung (Dietmar, 11.09.2026, Entscheidung "B"): eine
     * Wurzel, deren eigene powerID in einer ANDEREN Wurzel als Mitglied mit
     * POSITIVEM Faktor steckt, ist in deren Summe bereits enthalten - sie
     * gehoert eine Ebene tiefer (erreichbar ueber das Aufschachteln des
     * Sammelknotens), nicht zusaetzlich neben ihn. Live-Fall: "Licht EG"/
     * "Licht OG" behielten ihre alte Dashboard-Zuordnung, als "Licht Gesamt"
     * darueber gesetzt wurde - alle drei standen auf Ebene 1, die Beleuchtung
     * zaehlte doppelt in die sichtbaren Abfluesse. MeterHubVirtual meldet je
     * Instanz nur die eigene Ebene und weiss nichts von einer Verwendung als
     * Mitglied (Vertragskonvention 03.09.2026) - die Zusammenfuehrung ist
     * deshalb Sache der Kachel ("Rekursion loest das Dashboard selbst").
     *
     * NUR positive Faktoren: negative Mitglieder werden ABGEZOGEN, nicht
     * enthalten (Dietmars "Hausverbrauch ohne Wallboxen" fuehrt Herd, WB1,
     * WB2 mit Faktor -100 - die muessen eigene Knoten bleiben). Kernknoten
     * (pv/battery/grid/house) nie ausblenden. Ketten (A in B, B in C) werden
     * iterativ aufgeloest; ein Zyklus ohne unbeanspruchte Spitze (Fehl-
     * konfiguration) blendet nichts aus, statt alles verschwinden zu lassen.
     */
    /** Geraete, die als Gruppenmitglied in der Geraeteliste auftauchen muessen (siehe applyDeviceGroups()). */
    private array $groupCandidates = [];

    /**
     * Gruppen ueber den Gruppennamen (0.16.0, Dietmar 22.11.2026: mehrere Wallboxen als "Ladepark", Wallbox mit Licht und Werkstatt als
     * "Garage"). Ein Geraet gehoert zu der Gruppe, die in der Geraeteliste der Kachel (Spalte "Gruppe") steht, sonst zu der aus seinem
     * Vertrag ('groupName', z. B. ChargerHub charger 1.14); "-" in der Spalte = keine Gruppe. Gleiche Namen (ohne Gross-/Kleinschreibung)
     * ergeben EINEN Knoten mit berechneter Summe ('sumPowerIDs'), der wie jeder Sammelknoten eine Ebene tiefer aufklappt. Eine Gruppe braucht
     * mindestens zwei Mitglieder. Nicht aufgenommen werden Kernrollen (Solar, Batterie, Netz, Haus), ausgeblendete Geraete, Geraete ohne
     * Leistungsvariable und Geraete, die schon positives Mitglied eines Sammelzaehlers sind (die Zuordnung dort gilt, sonst wuerde die
     * Leistung doppelt gezaehlt). Laeuft NACH attachMembers(); die Mitglieder-Wurzeln blendet danach hideRootsContainedInGroups() aus.
     */
    private function applyDeviceGroups(array $devices): array
    {
        $this->groupCandidates = [];
        $overrides = $this->deviceOverrideMap();
        $core = ['pv', 'battery', 'grid', 'house'];
        $claimed = [];
        foreach ($devices as $d) {
            foreach (($d['members'] ?? []) as $m) {
                if ((int) ($m['powerID'] ?? 0) > 0 && (float) ($m['factor'] ?? 100) > 0) {
                    $claimed[(int) $m['powerID']] = true;
                }
            }
        }
        $byName = [];
        foreach ($devices as $d) {
            $pid = (int) ($d['powerID'] ?? 0);
            $fn = (string) ($d['function'] ?? '');
            if (!empty($d['hasMembers']) || $pid <= 0 || in_array($fn, $core, true) || isset($claimed[$pid])) {
                continue;
            }
            $o = $this->overrideFor($d, $overrides) ?? ['enabled' => true, 'name' => '', 'group' => ''];
            if (($o['enabled'] ?? true) === false) {
                continue;
            }
            $this->groupCandidates[] = $d;
            $name = trim((string) ($o['group'] ?? ''));
            if ($name === '') {
                $name = trim((string) ($d['groupName'] ?? ''));
            }
            if ($name === '' || $name === '-') {
                continue;
            }
            $name = function_exists('mb_substr') ? mb_substr($name, 0, 60) : substr($name, 0, 60);
            $key = function_exists('mb_strtolower') ? mb_strtolower($name) : strtolower($name);
            $byName[$key]['name'] = $byName[$key]['name'] ?? $name;
            $byName[$key]['devices'][] = $d;
        }
        foreach ($byName as $g) {
            if (count($g['devices']) < 2) {
                continue;
            }
            $members = [];
            $sum = [];
            $functions = [];
            $allWallbox = true;
            foreach ($g['devices'] as $d) {
                $members[] = [
                    'name' => (string) ($d['label'] ?? ''), 'function' => (string) ($d['function'] ?? 'other'), 'factor' => 100,
                    'powerID' => (int) $d['powerID'], 'energyImportID' => (int) ($d['energyImportID'] ?? 0),
                    'energyExportID' => (int) ($d['energyExportID'] ?? 0), 'socID' => (int) ($d['socID'] ?? 0),
                ];
                $sum[] = [(int) $d['powerID'], (float) ($d['powerScale'] ?? 1.0), (int) ($d['powerSign'] ?? 1)];
                $fn = (string) ($d['function'] ?? 'other');
                $functions[$fn] = true;
                if ($this->normalizeDeviceCategory($fn) !== 'wallbox') {
                    $allWallbox = false;
                }
            }
            $groupFn = $allWallbox ? 'wallboxgroup' : (count($functions) === 1 ? (string) array_key_first($functions) : 'other');
            $devices[] = $this->attachMembers([
                'function' => $groupFn, 'label' => $g['name'], 'source' => 'group', 'instanceID' => 0, 'powerID' => 0,
                'measured' => true, 'category' => 'verbraucher', 'sumPowerIDs' => $sum, 'members' => $members, 'groupName' => $g['name'],
            ]);
        }
        return $devices;
    }

    /** Beim Aufschachteln ausgeblendete Wallboxen (nur waehrend der Discovery gefuellt, dann im Attribut AbsorbedWallboxes). */
    private array $absorbedWallboxes = [];

    private function hideRootsContainedInGroups(array $devices): array
    {
        $this->absorbedWallboxes = [];
        $devices = array_values($devices);
        $core = ['pv', 'battery', 'grid', 'house'];
        // powerID -> Index der beanspruchenden Wurzel (nur positive Mitglieder)
        $claimedBy = [];
        foreach ($devices as $i => $d) {
            foreach (($d['members'] ?? []) as $m) {
                $pid = (int) ($m['powerID'] ?? 0);
                $factor = (float) ($m['factor'] ?? 100);
                if ($pid > 0 && $factor > 0 && !isset($claimedBy[$pid])) {
                    $claimedBy[$pid] = $i;
                }
            }
        }
        if (count($claimedBy) === 0) {
            return $devices;
        }
        $hidden = [];
        $changed = true;
        $guard = 0;
        while ($changed && $guard++ <= self::MEMBER_MAX_DEPTH) {
            $changed = false;
            foreach ($devices as $i => $d) {
                if (isset($hidden[$i])) {
                    continue;
                }
                $pid = (int) ($d['powerID'] ?? 0);
                if ($pid <= 0 || !isset($claimedBy[$pid])) {
                    continue;
                }
                $parent = $claimedBy[$pid];
                if ($parent === $i) {
                    continue; // Selbstbezug - ignorieren
                }
                // Kernknoten (pv/battery/grid/house) nur dann ausblenden, wenn
                // der beanspruchende Sammelknoten DIESELBE Funktion traegt -
                // dann bleibt die Rolle auf Ebene 1 vertreten (Solarpark,
                // 11.09.2026: 24 Wechselrichter "PV-Erzeugung" standen neben
                // ihrem eigenen PV-Sammelzaehler "Trafo 4.1", weil die
                // urspruengliche Fassung Kernknoten pauschal ausnahm). Ein
                // Netz- oder PV-Knoten in einem Verbraucher-Sammelzaehler
                // bleibt dagegen weiterhin stehen.
                $fnI = (string) ($d['function'] ?? '');
                if (in_array($fnI, $core, true) && $fnI !== (string) ($devices[$parent]['function'] ?? '')) {
                    continue;
                }
                // Die beanspruchende Wurzel muss selbst unbeansprucht (= bleibt
                // sichtbar) oder bereits als Kettenglied ausgeblendet sein -
                // erst dann ist die Kette nach oben bis zu einem sichtbaren
                // Sammelknoten geschlossen.
                $parentPid = (int) ($devices[$parent]['powerID'] ?? 0);
                $parentVisibleRoot = !isset($claimedBy[$parentPid])
                    || in_array((string) ($devices[$parent]['function'] ?? ''), $core, true);
                if ($parentVisibleRoot || isset($hidden[$parent])) {
                    $hidden[$i] = $parent;
                    $changed = true;
                }
            }
        }
        if (count($hidden) === 0) {
            return $devices;
        }
        $absorbed = [];
        foreach ($hidden as $i => $parent) {
            if ($this->normalizeDeviceCategory((string) ($devices[$i]['function'] ?? '')) === 'wallbox'
                && (int) ($devices[$i]['plugStateID'] ?? 0) > 0 && (int) ($devices[$i]['powerID'] ?? 0) > 0) {
                $absorbed[] = $devices[$i];
            }
        }
        $this->absorbedWallboxes = $absorbed;
        foreach ($hidden as $i => $parent) {
            $this->SendDebug(NRGDASH_Text::t('Nesting'), NRGDASH_Text::t(
                'Level 1: "%s" hidden - positive member of "%s", reachable one level deeper there',
                (string) ($devices[$i]['label'] ?? '?'),
                (string) ($devices[$parent]['label'] ?? '?')
            ), 0);
        }
        return array_values(array_filter($devices, function ($d, $i) use ($hidden) {
            return !isset($hidden[$i]);
        }, ARRAY_FILTER_USE_BOTH));
    }

    /**
     * Hoechstens EIN Netzknoten je REDUNDANTER Messgruppe (Dietmar,
     * 11.09.2026, Entscheidung "a", 18.09.2026 praezisiert nach Fund
     * MeterHub-Sitzung/Solarpark Hofweier). Live-Fall Ursprungsbug:
     * "Netzanschluss" (MeterHub, realtime, mit InverterHub-"Netz" als
     * Fallback) UND "Inexogy Zaehler (Netzanschluss)" (MeterHub, delayed,
     * billing) standen beide als grid-Wurzel - die Redundanz-Erkennung
     * haengt einen verzoegerten Zaehler nur an einen Cluster mit weniger als
     * zwei Mitgliedern, der war aber schon voll. Folge: der Preis (erster
     * grid-Knoten) hing am verzoegerten Zaehler mit 0 W, die Mittelpillen-
     * Bilanz rechnete damit statt mit dem echten Netzaustausch.
     *
     * URSPRUENGLICHER FEHLER (18.09.2026): die Regel kollabierte pauschal
     * JEDEN weiteren grid-Eintrag in einen einzigen Knoten - bei Solarpark
     * Hofweier verschwand dadurch "NAP Albersboesch" (ein zweiter, physisch
     * eigenstaendiger Netzanschlusspunkt derselben Anlage, eigene MeterHub-
     * Instanz) komplett aus dem Energiefluss, obwohl er kein redundanter
     * Zweitmesswert von Hofweier ist, sondern ein echter, unabhaengiger
     * Anschluss (Dietmars Entscheidung: mehrere echte NAPs sollen
     * gleichzeitig sichtbar sein). Jetzt kollabiert nur noch, was das
     * MeterHub-Feld 'latency'==='delayed' oder 'authority'==='billing'
     * traegt (verzoegerte/Abrechnungs-Zweitmessung DESSELBEN Anschlusses,
     * verlaesslich vom liefernden Modul selbst gekennzeichnet) - ein
     * echtzeitfaehiger, nicht als Abrechnung markierter grid-Eintrag bleibt
     * als EIGENER Primaerknoten stehen, egal wie viele es gibt.
     *
     * Bewusste Einschraenkung: die Mittelpillen-Bilanz (EstimateHouseLoadW())
     * nutzt weiterhin nur primaryGridDevice() (den ERSTEN Primaerknoten) -
     * bei mehreren echten NAPs ist die Saldo-Rechnung fuer eine einzelne
     * Anlage mit EINEM Netzanschluss gedacht und bei einem Mehr-NAP-Park
     * kein vollstaendiges Bild. Das ist eine bewusst unveraenderte, separate
     * Frage (Dietmar hat nur die Sichtbarkeit im Energiefluss angefragt).
     */
    private function collapseToSingleGrid(array $devices): array
    {
        $devices = array_values($devices);
        $gridIdx = [];
        foreach ($devices as $i => $d) {
            if (($d['function'] ?? '') === 'grid') {
                $gridIdx[] = $i;
            }
        }
        if (count($gridIdx) === 0) {
            return $devices;
        }
        if (count($gridIdx) === 1) {
            $devices[$gridIdx[0]]['isPrimaryGrid'] = true;
            return $devices;
        }
        // Vom Nutzer ausgeblendete Kandidaten duerfen den Primaerknoten nicht
        // gewinnen (Fund sirkentucky, 16.09.2026): die "Anzeigen"-Einstellung
        // greift erst spaeter in buildPayload() - lief die Auswahl hier ohne
        // Ruecksicht darauf, konnte ein ausgeblendetes, aber "echtzeitfaehig"
        // bewertetes Wechselrichter-Netzfeld (score +6) einer manuell
        // eingetragenen, aber sichtbaren EVU-Variable (score +1) den Platz
        // wegnehmen - der gewaehlte Primaerknoten fiel dann selbst der
        // Sichtbarkeitsfilterung zum Opfer, und die Kachel zeigte am Ende gar
        // keine Netz-Bubble mehr. Nur wenn ALLE Kandidaten ausgeblendet sind,
        // faellt die Auswahl auf die bisherige Score-Regel ueber alle zurueck.
        $overrides = $this->deviceOverrideMap();
        $visibleIdx = array_values(array_filter($gridIdx, function ($i) use ($devices, $overrides) {
            $o = $this->overrideFor($devices[$i], $overrides);
            return ($o['enabled'] ?? true) !== false;
        }));
        $candidateIdx = $visibleIdx !== [] ? $visibleIdx : $gridIdx;
        $primary = $candidateIdx[0];
        $best = $this->sourceRichnessScore($devices[$primary]);
        foreach ($candidateIdx as $i) {
            $s = $this->sourceRichnessScore($devices[$i]);
            if ($s > $best) {
                $best = $s;
                $primary = $i;
            }
        }
        $devices[$primary]['isPrimaryGrid'] = true;
        $drop = [];
        foreach ($gridIdx as $i) {
            if ($i === $primary) {
                continue;
            }
            $other = $devices[$i];
            $latency = $other['latency'] ?? (($other['source'] ?? '') === 'inverterhub' ? 'realtime' : '');
            $isBillingOrDelayed = $latency === 'delayed' || ($other['authority'] ?? '') === 'billing';
            if (!$isBillingOrDelayed) {
                // Echtzeitfaehig UND nicht als Abrechnung markiert - ein
                // eigenstaendiger Netzanschluss (z.B. ein zweiter NAP eines
                // Solarparks), kein redundanter Zweitmesswert. Bleibt als
                // eigener Primaerknoten stehen statt zu kollabieren.
                $devices[$i]['isPrimaryGrid'] = true;
                continue;
            }
            $hasFallback = (int) ($devices[$primary]['fallbackPowerID'] ?? 0) > 0;
            if (!$hasFallback && $latency === 'realtime' && (int) ($other['powerID'] ?? 0) > 0) {
                $devices[$primary]['fallbackPowerID']       = (int) $other['powerID'];
                $devices[$primary]['fallbackEnergyImportID'] = (int) ($other['energyImportID'] ?? 0);
                $devices[$primary]['fallbackMeasured']       = (bool) ($other['measured'] ?? true);
                $devices[$primary]['fallbackLabel']          = (string) ($other['label'] ?? ($other['source'] ?? 'Fallback'));
                $devices[$primary]['fallbackPowerSign']      = (int) ($other['powerSign'] ?? 1);
                $role = 'Fallback';
            } else {
                $devices[$primary]['secondaryGrid'][] = [
                    'label'          => (string) ($other['label'] ?? ''),
                    'powerID'        => (int) ($other['powerID'] ?? 0),
                    'energyImportID' => (int) ($other['energyImportID'] ?? 0),
                    'energyExportID' => (int) ($other['energyExportID'] ?? 0),
                    'latency'        => $latency,
                    'authority'      => (string) ($other['authority'] ?? ''),
                    'source'         => (string) ($other['source'] ?? ''),
                    'instanceID'     => (int) ($other['instanceID'] ?? 0),
                ];
                $role = ($other['authority'] ?? '') === 'billing' ? NRGDASH_Text::t('billing secondary source') : NRGDASH_Text::t('secondary source');
            }
            $this->SendDebug(NRGDASH_Text::t('Grid meter'), NRGDASH_Text::t(
                'Level 1: "%s" (%s) attached as %s to "%s" - delayed/billing second measurement of the same connection',
                (string) ($other['label'] ?? '?'), $latency !== '' ? $latency : NRGDASH_Text::t('without latency'), $role,
                (string) ($devices[$primary]['label'] ?? '?')
            ), 0);
            $drop[$i] = true;
        }
        return array_values(array_filter($devices, function ($d, $i) use ($drop) {
            return !isset($drop[$i]);
        }, ARRAY_FILTER_USE_BOTH));
    }

    /**
     * DIE eine Auswahlstelle fuer "den" Netzzaehler (Dietmar, 11.09.2026,
     * Entscheidung "b"). Vorher waehlten vier Stellen unterschiedlich -
     * Preis-Sparkline, PV-Ersparnis und Mittelpille den ERSTEN grid-Eintrag,
     * die Hauslast-Schaetzung den LETZTEN - und lieferten damit zwei
     * Antworten im selben Bild. Nach collapseToSingleGrid() gibt es nur
     * noch einen; dieser Helfer sichert das gegen Rueckfall ab.
     * Liefert den Index in $devices oder null.
     */
    private function primaryGridDevice(array $devices): ?int
    {
        foreach ($devices as $i => $d) {
            if (!empty($d['isPrimaryGrid'])) {
                return $i;
            }
        }
        foreach ($devices as $i => $d) {
            if (($d['function'] ?? '') === 'grid') {
                return $i;
            }
        }
        return null;
    }

    /** Manuelle 'Members'-Zeilen (Type/Name/VariableID/Factor/...) -> Vertragsform. */
    private function normalizeManualMembers(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) { continue; }
            $vid = (int) ($row['VariableID'] ?? $row['powerID'] ?? 0);
            if ($vid <= 0) { continue; }
            $m = [
                'name'           => (string) ($row['Name'] ?? $row['name'] ?? ''),
                'function'       => (string) ($row['Type'] ?? $row['function'] ?? 'other'),
                'factor'         => (float) ($row['Factor'] ?? $row['factor'] ?? 100),
                'powerID'        => $vid,
                'energyImportID' => (int) ($row['EnergyImportID'] ?? $row['energyImportID'] ?? 0),
                'energyExportID' => (int) ($row['EnergyExportID'] ?? $row['energyExportID'] ?? 0),
            ];
            if (!empty($row['SocID'])) { $m['socID'] = (int) $row['SocID']; }
            if (!empty($row['SwitchID'])) { $m['switchID'] = (int) $row['SwitchID']; }
            if (!empty($row['SwitchStateID'])) { $m['switchStateID'] = (int) $row['SwitchStateID']; }
            if (!empty($row['Members']) && is_array($row['Members'])) {
                $m['members'] = $this->normalizeManualMembers($row['Members']);
            }
            $out[] = $m;
        }
        return $out;
    }

    /**
     * Eine Mitgliederliste (Vertragsform) auf die Kachel-Normalform bringen.
     * $parentFunction: Rueckfall fuer Mitglieder ohne eigene 'function'
     * (MeterHub liefert keine - ein Mitglied ist dort nur "ein Term").
     */
    private function normalizeMemberList(array $raw, string $parentKey, string $parentFunction, int $depth): array
    {
        $out = [];
        foreach (array_values($raw) as $i => $m) {
            if (!is_array($m)) { continue; }
            $pid = (int) ($m['powerID'] ?? 0);
            $srcInst = ($pid > 0 && IPS_VariableExists($pid)) ? (int) IPS_GetParent($pid) : 0;
            $nested = $m['members'] ?? null; // manuelle Verschachtelung
            // Anzahl statt nur ja/nein (Dietmar, 11.09.2026: auf Ebene 2 zeigte
            // "Licht EG" das "›"-Badge statt der Zahl seiner 8 Raeume - das
            // "›" ist nur fuer Sammelknoten mit UNBEKANNTER Mitgliederzahl).
            $kidCount = is_array($nested) ? count($nested) : 0;
            if ($kidCount === 0 && $depth < self::MEMBER_MAX_DEPTH && $srcInst > 0 && $this->isMhubvInstance($srcInst)) {
                $kidCount = count($this->mhubvMembersOf($srcInst));
            }
            $hasKids = $kidCount > 0;
            $out[] = [
                'key'            => $parentKey . '>' . $i,
                // Rueckfall ohne eigenen Namen (Dietmar, 11.09.2026: "Mitglied
                // 1-12" - MeterHub-Zeilen ohne Namen): der Name der Instanz,
                // unter der die Leistungsvariable liegt (z. B. der Z-Wave-
                // Aktor "Licht Küche/Esszimmer"), erst dann "Mitglied N".
                'label'          => trim((string) ($m['name'] ?? $m['label'] ?? ''))
                    ?: ($srcInst > 0 ? trim(IPS_GetName($srcInst)) : '')
                    ?: NRGDASH_Text::t('Member %d', $i + 1),
                'function'       => (string) ($m['function'] ?? $parentFunction),
                'factor'         => (float) ($m['factor'] ?? 100),
                'powerID'        => $pid,
                'energyImportID' => (int) ($m['energyImportID'] ?? 0),
                'energyExportID' => (int) ($m['energyExportID'] ?? 0),
                'socID'          => (int) ($m['socID'] ?? 0),
                'instanceID'     => $srcInst,
                'hasMembers'     => $hasKids,
                'memberCount'    => $kidCount,
                // Schaltgruppen (MeterHub-Vertrag 1.4, 03.09.2026): switchID
                // (Bool, per EnableAction() steuerbar wie chargeEnableID) je
                // Mitglied - auch bei abgezogenen Zeilen (einzeln bleibt ein
                // Mitglied schaltbar, auch wenn es nicht zur Gruppensumme
                // zaehlt). switchStateID (0 aus/1 teilweise/2 an) nur bei
                // Mitgliedern, die selbst wieder eine Gruppe sind.
                'switchID'       => (int) ($m['switchID'] ?? 0),
                'switchStateID'  => (int) ($m['switchStateID'] ?? 0),
            ];
        }
        return $out;
    }

    /**
     * Schaetzzaehler (MeterHubEstimate, Vertrag MHUBE_GetFunctions im Format von MHUBV, SUITE.md Fremdanbindung Regel 7): die Werte sind
     * geschaetzt, nicht gemessen - sie werden nur angezeigt (measured/energyMeasured false, estimated true) und nie fuer Regelung oder
     * Messwert-Entscheidungen genutzt. Deshalb: Kernrollen (Solar, Batterie, Netz, Haus) uebernimmt die Kachel NICHT von einem Schaetzzaehler,
     * und mergeRedundantSources() nimmt ihn nie als Ersatzquelle.
     */
    private function discoverEstimateMeters(): array
    {
        $out = [];
        foreach ($this->discoverListContract(NRGDASH_GUID_METERHUBE, 'MHUBE_GetFunctions', 'meterhub') as $e) {
            if (in_array($e['function'] ?? '', ['pv', 'battery', 'grid', 'house'], true)) {
                continue;
            }
            $e['measured'] = false;
            $e['energyMeasured'] = false;
            $e['estimated'] = true;
            $out[] = $e;
        }
        return $out;
    }

    private function isMhubvInstance(int $inst): bool
    {
        if ($inst <= 0 || !IPS_InstanceExists($inst)) { return false; }
        return (IPS_GetInstance($inst)['ModuleInfo']['ModuleID'] ?? '') === NRGDASH_GUID_METERHUBV;
    }

    /** Instanz-Feld 'members' einer MeterHubVirtual-Instanz (Vertrag 1.3), leer wenn nicht vorhanden. */
    private function mhubvMembersOf(int $inst): array
    {
        if (!function_exists('MHUBV_GetFunctions') || !$this->isMhubvInstance($inst)) { return []; }
        try {
            $raw = @MHUBV_GetFunctions($inst);
        } catch (\Throwable $e) {
            return [];
        }
        $data = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($data)) { return []; }
        // Instanz-Feld bevorzugen (immer da, auch bei Zwischenknoten ohne
        // Funktion), Zuordnungs-Feld als Rueckfall.
        if (!empty($data['members']) && is_array($data['members'])) { return $data['members']; }
        foreach (($data['assignments'] ?? []) as $a) {
            if (is_array($a) && !empty($a['members']) && is_array($a['members'])) { return $a['members']; }
        }
        return [];
    }

    /**
     * Mitglieder eines beliebigen Schluessels (Top-Level-Geraet ODER Mitglied
     * jeder Tiefe) - fuer den ?members=-Hook. Liefert die Kachel-Normalform
     * inkl. aufgeloestem Momentanwert ('value') und SOC.
     */
    /**
     * Fahrzeug-Zuordnung fuer Wallboxen, die als Mitglied einer Gruppe (z. B. MeterHub "Ladestation" mit WB 1/WB 2) auf Ebene 1 ausgeblendet sind:
     * AssignVehicles() laeuft ueber diese ausgeblendeten Wallboxen (sie tragen den Stecker-Zustand), das Ergebnis wird je Leistungsvariable
     * geliefert, damit MembersForKey() es dem sichtbaren Mitglied auf Ebene 2 mitgibt. [powerID => [name, soc, rangeKm]]
     */
    private function AbsorbedVehicleMap(): array
    {
        $rows = json_decode((string) $this->ReadAttributeString('AbsorbedWallboxes'), true);
        if (!is_array($rows) || count($rows) === 0) {
            return [];
        }
        $vehicles = $this->AllVehicles();
        if (count($vehicles) === 0) {
            return [];
        }
        $rows = array_values($rows);
        $out = [];
        foreach ($this->AssignVehicles($rows, $vehicles) as $idx => $a) {
            $v = $vehicles[$a['v']] ?? null;
            $pid = (int) ($rows[$idx]['powerID'] ?? 0);
            if ($v === null || $pid <= 0 || !IPS_VariableExists((int) $v['socID'])) {
                continue;
            }
            $out[$pid] = ['name' => (string) $v['name'], 'soc' => round((float) GetValue((int) $v['socID'])), 'rangeKm' => $v['rangeKm'] ?? null];
            $this->PublishVehicleNameToChargerHub($rows[$idx], (string) $v['name'], (bool) $a['correlated']);
        }
        return $out;
    }

    private function MembersForKey(string $key): array
    {
        $parent = $this->FindDeviceByKey($key);
        if ($parent === null) { return []; }
        $parentFunction = (string) ($parent['function'] ?? 'other');
        $depth = substr_count($key, '>') + 1;
        $list = null;
        if (!empty($parent['members']) && is_array($parent['members'])) {
            // Top-Level (schon normalisiert) oder manuell verschachtelt (roh)
            $first = reset($parent['members']);
            $list = (is_array($first) && isset($first['key']))
                ? $parent['members']
                : $this->normalizeMemberList($parent['members'], $key, $parentFunction, $depth);
        } elseif (($parent['instanceID'] ?? 0) > 0 && $this->isMhubvInstance((int) $parent['instanceID'])) {
            $list = $this->normalizeMemberList($this->mhubvMembersOf((int) $parent['instanceID']), $key, $parentFunction, $depth);
        }
        if (!is_array($list)) { return []; }
        foreach ($list as &$m) {
            $m['value'] = ($m['powerID'] > 0) ? $this->resolveVariableValue((int) $m['powerID']) : null;
            // Netz-Mitglieder (z. B. NAPs unter "Solarpark 1 + 2") stammen aus
            // MeterHub-Sammelzaehlern und zaehlen "+ = Bezug" - in Kachel-
            // Konvention drehen wie die Wurzel (siehe normalizeEntry()). Regel
            // bewusst an der Funktion, nicht am Elternteil: ab Ebene 3 ist das
            // Elternteil selbst ein synthetisches Mitglied (source 'member').
            if ($m['value'] !== null && ($m['function'] ?? '') === 'grid') {
                $m['value'] = -$m['value'];
            }
            $m['soc'] = (!empty($m['socID']) && IPS_VariableExists((int) $m['socID'])) ? $this->resolveVariableValue((int) $m['socID']) : null;
            $m['switchable'] = (!empty($m['switchID']) && IPS_VariableExists((int) $m['switchID']));
            $m['switchOn'] = $m['switchable'] ? (bool) GetValueBoolean((int) $m['switchID']) : null;
            $m['switchState'] = (!empty($m['switchStateID']) && IPS_VariableExists((int) $m['switchStateID'])) ? (int) GetValue((int) $m['switchStateID']) : null;
            $m['detailKey'] = $m['key'];
        }
        unset($m);
        // Zugeordnetes Fahrzeug der ausgeblendeten ChargerHub-Wallbox auf das sichtbare Mitglied uebertragen (gleiche Leistungsvariable)
        $veh = $this->AbsorbedVehicleMap();
        if ($veh) {
            foreach ($list as &$m) {
                $pid = (int) ($m['powerID'] ?? 0);
                if ($pid > 0 && isset($veh[$pid])) {
                    $m['sub'] = $veh[$pid]['name'];
                    $m['soc'] = $veh[$pid]['soc'];
                    if (!empty($veh[$pid]['rangeKm'])) {
                        $m['vehicleRangeKm'] = $veh[$pid]['rangeKm'];
                    }
                }
            }
            unset($m);
        }
        return $list;
    }

    /** Loest einen Mitglieds-Schluessel (<Key>'>'<i>...) zu einem synthetischen Geraet auf. */
    private function resolveMemberChain(string $key): ?array
    {
        $parts = explode('>', $key);
        $rootKey = array_shift($parts);
        $node = null;
        foreach ($this->GetDevices() as $d) {
            if ($this->deviceKey($d) === $rootKey) { $node = $d; break; }
        }
        if ($node === null) { return null; }
        $curKey = $rootKey;
        foreach ($parts as $idxStr) {
            if (!ctype_digit((string) $idxStr)) { return null; }
            $idx = (int) $idxStr;
            $depth = substr_count($curKey, '>') + 1;
            $parentFunction = (string) ($node['function'] ?? 'other');
            $list = null;
            if (!empty($node['members']) && is_array($node['members'])) {
                $first = reset($node['members']);
                $list = (is_array($first) && isset($first['key']))
                    ? $node['members']
                    : $this->normalizeMemberList($node['members'], $curKey, $parentFunction, $depth);
                $rawList = $node['members'];
            } elseif (($node['instanceID'] ?? 0) > 0 && $this->isMhubvInstance((int) $node['instanceID'])) {
                $rawList = $this->mhubvMembersOf((int) $node['instanceID']);
                $list = $this->normalizeMemberList($rawList, $curKey, $parentFunction, $depth);
            } else {
                return null;
            }
            if (!isset($list[$idx])) { return null; }
            $m = $list[$idx];
            // Manuell verschachtelte Roh-Mitglieder mitfuehren, damit die
            // naechste Runde sie wiederfindet.
            $rawChild = (isset($rawList) && is_array($rawList)) ? (array_values($rawList)[$idx] ?? []) : [];
            $node = $this->synthesizeMemberDevice($m, isset($rawChild['members']) ? $rawChild['members'] : null);
            $curKey = $m['key'];
        }
        return $node;
    }

    /** Ein Mitglied als vollwertiges Geraet (fuer BuildDetailPayload/DetailValues). */
    private function synthesizeMemberDevice(array $m, ?array $rawNested): array
    {
        $d = [
            'function'       => (string) ($m['function'] ?? 'other'),
            'label'          => (string) ($m['label'] ?? NRGDASH_Text::t('Member')),
            'powerID'        => (int) ($m['powerID'] ?? 0),
            'energyImportID' => (int) ($m['energyImportID'] ?? 0),
            'energyExportID' => (int) ($m['energyExportID'] ?? 0),
            'measured'       => true,
            'source'         => 'member',
            'instanceID'     => (int) ($m['instanceID'] ?? 0),
            'category'       => 'verbraucher',
            'factor'         => (float) ($m['factor'] ?? 100),
            'detailKey'      => (string) ($m['key'] ?? ''),
            'hasMembers'     => (bool) ($m['hasMembers'] ?? false),
            // Netz-Mitglied = MeterHub-Konvention "+ = Bezug" (siehe
            // MembersForKey()) - damit auch die Detailseite eines Mitglieds
            // Bezug/Einspeisung richtig herum zeigt.
            'powerSign'      => ((string) ($m['function'] ?? '') === 'grid') ? -1 : 1,
        ];
        if (!empty($m['socID'])) { $d['socID'] = (int) $m['socID']; }
        if (!empty($m['switchID'])) { $d['switchID'] = (int) $m['switchID']; }
        if (!empty($m['switchStateID'])) { $d['switchStateID'] = (int) $m['switchStateID']; }
        if (is_array($rawNested) && count($rawNested) > 0) { $d['members'] = $rawNested; }
        return $d;
    }

    private function FindDeviceByKey(string $key): ?array
    {
        // Mitglieds-Schluessel (Aufschachteln): <Geraete-Key>'>'<Index>...
        if (strpos($key, '>') !== false) {
            return $this->resolveMemberChain($key);
        }
        foreach ($this->GetDevices() as $d) {
            if ($this->deviceKey($d) === $key) {
                return $d;
            }
        }
        return null;
    }

    /**
     * Baut die Nutzlast der Detailseite. Kernprinzip 2 (CLAUDE.md) gilt
     * auch hier: es wird KEIN Geraetetyp hart verdrahtet - stattdessen
     * werden generisch ALLE Vertragsfelder mit `ID`/`IDs`-Suffix des
     * Geraets aufgeloest (Name der Variable + formatierter Wert). Dadurch
     * zeigen Zaehler automatisch ihre Stromeigenschaften (Spannung/Strom/
     * cos φ/Frequenz je Phase, sofern MeterHub sie liefert) und Fahrzeuge/
     * Wallboxen ihre eigenen Felder (SOC, Reichweite, Steckerstatus, ...)
     * - der Anbieter entscheidet ueber seine GetFunctions-Felder, was
     * erscheint, ohne dass hier je eine Zeile angepasst werden muss.
     */
    private function BuildDetailPayload(string $key, string $dayStr): array
    {
        $d = $this->FindDeviceByKey($key);
        if ($d === null) {
            return ['ok' => false, 'error' => NRGDASH_Text::t('Device not found - please reopen the tile (the device list has changed).')];
        }
        // Nutzer-Umbenennung (Formular) auch auf der Detailseite anzeigen.
        $overrides = $this->deviceOverrideMap();
        $o = $overrides[$key] ?? null;
        $label = !empty($o['name']) ? $o['name'] : ($d['label'] ?? ($d['function'] ?? NRGDASH_Text::t('Device')));

        // MPPT-Strangvergleich + Isolationswiderstand fuer den Solar-Knoten
        // (Dietmar, 28.08.2026: "wuerden mich die ganzen String- bzw.
        // MPPT-Daten interessieren, Isolationswiderstand ist auch wichtig").
        // Diese Werte leben NICHT im Geraete-Vertrag (GetDevices()), sondern
        // im separaten Diagnose-Vertrag (GetDiagnostics()/resolveDiagnostics(),
        // von InverterHubMonitor abgeleitet) - deshalb tauchten sie bislang
        // nicht generisch in DetailValues() auf. Zuordnung bleibt type-
        // neutral: nicht per Geraete-Instanz verknuepft, sondern ueber den
        // eigenen 'type'-String der Diagnose-Eintraege ("mppt"/"riso" enthalten)
        // erkannt - unabhaengig vom Wechselrichter-Hersteller. Die gefundenen
        // *ID(s)-Felder werden einfach in $d gemischt, DetailValues() rendert
        // sie danach automatisch mit, ohne eigene Sonderbehandlung.
        if (($d['function'] ?? '') === 'pv') {
            foreach ($this->resolveDiagnostics() as $diag) {
                $type = (string) ($diag['type'] ?? '');
                // Fallback nur, wenn InverterHub-Vertrag 1.2 (mpptPowerIDs)
                // noch fehlt (aeltere Version oder anderer WR-Hersteller) -
                // sonst gaebe es die Strangleistung doppelt (einmal aus dem
                // Geraete-Vertrag, einmal aus der Diagnose).
                if (empty($d['mpptPowerIDs']) && stripos($type, 'mppt') !== false && !empty($diag['stringPowerIDs']) && is_array($diag['stringPowerIDs'])) {
                    $d['mpptStringIDs'] = $diag['stringPowerIDs'];
                }
                if (stripos($type, 'riso') !== false && !empty($diag['measuredID'])) {
                    $d['insulationResistanceID'] = $diag['measuredID'];
                }
            }
        }

        // Tagesauswahl (YYYY-MM-DD); DST-Regel: Kalendertag-Grenzen NIE
        // ueber feste Sekundenzahlen, deshalb strtotime auf dem Datum.
        $dayStart = strtotime('today');
        if ($dayStr !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dayStr)) {
            $parsed = strtotime($dayStr . ' 00:00:00');
            if ($parsed !== false) {
                $dayStart = $parsed;
            }
        }
        $dayEnd = min(time(), strtotime('+1 day', $dayStart));

        $instName = '';
        $modName = '';
        $iid = (int) ($d['instanceID'] ?? 0);
        if ($iid > 0 && IPS_InstanceExists($iid)) {
            $instName = IPS_GetName($iid);
            $inst = IPS_GetInstance($iid);
            $modName = $inst['ModuleInfo']['ModuleName'] ?? '';
        }

        // resolvePowerValue() modifiziert $d per Referenz (setzt 'usingFallback',
        // falls die primaere powerID gerade veraltet/leer ist und stattdessen
        // die redundante fallbackPowerID greift, siehe AssignRedundancy()).
        // MUSS vor der ID-Wahl fuer die Archiv-Diagramme laufen - sonst fragen
        // "Leistung" und "Energie je Tag" weiterhin die (ggf. tote/unarchivierte)
        // primaere Quelle ab, obwohl die Kachel laengst auf die Fallback-Quelle
        // umgeschaltet hat (Fund 28.08.2026: leeres Leistungsdiagramm bei einer
        // Wallbox, deren primaere powerID nicht mehr aktualisiert wurde).
        $powerNow = $this->resolvePowerValue($d);
        $powerID = (int) (!empty($d['usingFallback']) ? ($d['fallbackPowerID'] ?? 0) : ($d['powerID'] ?? 0));
        $archivingActive = $this->ArchivingActive($powerID);
        $powerSeries = $this->DaySeries($powerID, $dayStart, $dayEnd);
        // Archivreihe in Kachel-Konvention (+ = Einspeisung) - Netzbezug/
        // Einspeisung/Kosten der Detailseite haengen am Vorzeichen.
        if ($this->activePowerSign($d) === -1) {
            $powerSeries = array_map(function ($p) { return [$p[0], -$p[1]]; }, $powerSeries);
        }
        $energy = $this->DailyEnergyBars($d, $dayStart);
        $memberSeries = $this->DetailMemberSeries($key, $d, $dayStart, $dayEnd);
        // Gruppenknoten ohne eigene Messung (0.16.0): Leistung und Energie je Tag aus der Summe der Mitglieder
        if ($powerID <= 0 && ($d['source'] ?? '') === 'group' && $memberSeries !== null) {
            [$powerSeries, $energy] = $this->GroupSumFromMembers($memberSeries);
            $archivingActive = true;
        }
        $isToday = date('Y-m-d', $dayStart) === date('Y-m-d');
        return [
            'ok'        => true,
            'key'       => $key,
            'label'     => $label,
            'function'  => (string) ($d['function'] ?? ''),
            'source'    => trim($instName . ($modName !== '' ? ' (' . $modName . ')' : '')),
            'powerNow'  => $powerNow,
            'values'    => $this->DetailValues($d),
            'day'       => date('Y-m-d', $dayStart),
            'dayLabel'  => date(NRGDASH_Text::t('Y-m-d'), $dayStart),
            'isToday'   => $isToday,
            'power'     => $powerSeries,
            'archivingActive' => $archivingActive,
            'energy'    => $energy,
            // "Für mich"-Kennzahlen (Dietmar, 28.08.2026: "was einen als
            // Hausbesitzer interessieren könnte ... auch mit Blick auf
            // Krisen-/Katastrophenfälle") - siehe BuildHighlights().
            'highlights' => $this->BuildHighlights($d, $powerSeries, $energy, $isToday, $dayStart, $dayEnd),
            // Kosten je Ladesitzung (13.09.2026, EMS/Dietmar) - nur Wallboxen,
            // siehe ChargingSessions().
            'sessions'  => ($this->normalizeDeviceCategory($d['function'] ?? '') === 'wallbox')
                ? $this->ChargingSessions($this->SessionPowerIDs($key, $d, $powerID), $dayStart) : null,
            // Regelung und Plan je Wallbox (ChargerHub-Vertrag 1.9-1.12, 25.10.2026) - reine Anzeige, null ohne ChargerHub-Wallbox in diesem Knoten.
            'wbInfo'    => ($this->normalizeDeviceCategory($d['function'] ?? '') === 'wallbox')
                ? $this->WallboxStatusInfo($key, $d, $powerID) : null,
            // Stecker-Zeiten und Ladezeit aus dem Vertrag (ChargerHub CHUB 1.7,
            // 05.10.2026) - null, wenn der Anbieter die Felder nicht liefert.
            'plugInfo'  => ($this->normalizeDeviceCategory($d['function'] ?? '') === 'wallbox')
                ? $this->SessionPlugInfo($d) : null,
            // Kaskadierte Unterzaehler (Dietmar, 28.08.2026: "wenn es
            // hinter den Knotenpunkten weitere Unterzaehler geben wuerde ...
            // man koennte diese Erweiterung auch im Overlay fortfuehren").
            // Generisches Feld 'subMeters' = [{label, powerID}, ...] auf dem
            // Geraete-Eintrag - AKTUELL liefert das noch KEIN Partnermodul
            // (MeterHub hat bislang keine Eltern/Kind-Beziehung zwischen
            // Zaehlpunkten im Vertrag, siehe Dietmars Klarstellung: die
            // Kaskadierung muss von MeterHub selbst kommen, protokoll-
            // neutral - explizit NICHT an Zigbee2MQTT o.ae. gebunden). Diese
            // Zeile ist reine Anzeige-Vorbereitung: erscheint ein solches
            // Feld kuenftig in einem Geraete-Eintrag (gleich welcher
            // Quelle), zeigt die Detailseite die Unterzaehler automatisch -
            // heute ist die Liste in jedem echten Aufruf leer.
            'subMeters' => $this->ResolveSubMeters($d),
            // Gruppenzaehler/PV mit MPPT: Verlauf je Mitglied fuer "Einzeln"/"Gestapelt" (0.14.0), null ohne mindestens zwei Mitglieder
            'memberSeries' => $memberSeries,
            'renderedAt' => time(),
            'bg'        => $this->ColorOrEmpty($this->readIntProperty('ColorBackground', self::DEF_BACKGROUND)),
            'font'      => $this->FontStack($this->readStringProperty('FontFamily', self::DEF_FONT)),
            // Wallbox-Steuerung (30.08.2026, Dietmar: "na bau mal", nach
            // Abstimmung mit OCPPHub) - Start/Stop/Tages-Override direkt von
            // der Detailseite aus. Bewusst NUR bei OCPP-Ladepunkten (aktuell
            // einziger Transport mit diesen Funktionen; ChargerHub/Modbus
            // hat sie (noch) nicht) und NICHT, wenn eine andere Instanz die
            // Regelhoheit haelt (`externallyManaged`, z.B. EMS/Tibber/§14a) -
            // ein manueller Eingriff daneben waere genau die "zwei Regler auf
            // derselben Batterie"-Situation, die dieser Verbund vermeidet.
            'control'   => $this->ChargerControlInfo($d),
            // Schaltgruppen (09.09.2026) - siehe SwitchControlInfo(), analog
            // zu 'control' aber fuer geschaltete Aufschachteln-Mitglieder
            // statt Wallboxen; beide koennen nebeneinander null sein.
            'switchControl' => $this->SwitchControlInfo($d),
        ];
    }

    /**
     * Stecker-Zeiten und Ladezeit einer Wallbox (CHUB_GetFunctions 1.7,
     * 05.10.2026): pluggedInAtID/pluggedOutAtID (Unix-Zeitstempel),
     * chargeTimeSecID/connectionTimeSecID (Sekunden). Rein lesend, generische
     * Referenzfelder - kein Anbieter ist hart verdrahtet. Ein Zeitstempel
     * <= 1 Tag (0/1970) bedeutet "noch nie gewechselt" und zaehlt als
     * unbekannt. null, wenn der Eintrag KEINES der Felder hat (aeltere
     * Vertraege, andere Anbieter) - dann bleiben die aus der Ladeleistung
     * abgeleiteten Zeiten.
     */
    private function SessionPlugInfo(array $d): ?array
    {
        $has = false;
        $read = function (string $field, bool $isTime) use ($d, &$has) {
            $id = (int) ($d[$field] ?? 0);
            if ($id <= 0 || !IPS_VariableExists($id)) {
                return null;
            }
            $has = true;
            $v = (int) round((float) GetValue($id));
            if ($isTime) {
                return $v > 86400 ? $v : null;
            }
            return $v > 0 ? $v : null;
        };
        $info = [
            'inAt'    => $read('pluggedInAtID', true),
            'outAt'   => $read('pluggedOutAtID', true),
            'chargeSec' => $read('chargeTimeSecID', false),
            'connSec' => $read('connectionTimeSecID', false),
        ];
        $info['hasPlug'] = isset($d['pluggedInAtID']) && (int) $d['pluggedInAtID'] > 0 && IPS_VariableExists((int) $d['pluggedInAtID']);
        return $has ? $info : null;
    }

    /**
     * Liefert null, wenn dieses Geraet keine Wallbox-Steuerung anbietet
     * (kein Ladepunkt, oder eine andere Instanz haelt bereits die
     * Regelhoheit). $HOOK_PATH-Aktionen siehe ProcessHookData()
     * ('wallboxAction'), Zielinstanz ist IMMER die im Vertrag selbst
     * mitgelieferte instanceID des Ladepunkts (normalizeEntry()).
     *
     * Zwei Ebenen (30.08.2026, Dietmar: "die ChargerHub-Wallboxen genauso,
     * und eigentlich gäbe es noch mehr sinnvolle Steuerbefehle"):
     * 1) TRANSPORTNEUTRAL ueber den gemeinsamen Verbund-Vertrag (CHUB_
     *    GetFunctions 1.2, den OCPPHub feldgleich implementiert):
     *    'chargeEnableID'/'currentLimitID' sind normale, per EnableAction()
     *    RequestAction-gebundene IPS-Variablen - IPS_RequestAction() wirkt
     *    darauf unabhaengig vom Hersteller/Transport, OHNE dass wir
     *    irgendeine modulspezifische Funktion kennen muessen (CLAUDE.md
     *    Kernprinzip 2: type-neutral, kein Gerätetyp hart verdrahtet).
     *    Deckt ChargerHub UND OCPPHub gleichermassen ab.
     * 2) OCPP-SPEZIFISCH (echte RemoteStart/Stop-Transaktion, Tages-
     *    Override) - hat keine Entsprechung bei den Modbus-Wallboxen von
     *    ChargerHub (die kennen keine "Transaktion", nur den Dauerzustand
     *    ctl_enable) und bleibt deshalb an OHUBL_ManualStart() & Co.
     *    gebunden, nur wenn $d['transport'] === 'ocpp'.
     */
    private function ChargerControlInfo(array $d): ?array
    {
        // Demomodus (01.09.2026) - siehe Property-Docblock in Create():
        // steuert die Wallbox NICHT nur aus, sondern liefert direkt kein
        // 'control'-Feld, damit die Detailseite gar nicht erst versucht,
        // Schalter/Regler zu zeichnen - kein Sonderfall im Frontend noetig.
        if ($this->readBoolProperty('DemoMode', false)) {
            return null;
        }
        // normalizeDeviceCategory() statt eines woertlichen Vergleichs auf
        // 'charger' (03.09.2026, Fund: eine manuell eingetragene Wallbox
        // ohne Hub-Modul traegt 'function'=>'wallbox', nicht 'charger' -
        // beide meinen dieselbe Geraeteart, siehe AssignVehicles()-
        // Kommentar vom 29.07.2026 zum selben Muster).
        if ($this->normalizeDeviceCategory($d['function'] ?? '') !== 'wallbox') {
            return null;
        }
        if (!empty($d['externallyManaged'])) {
            return null;
        }
        $instanceID = (int) ($d['instanceID'] ?? 0);
        if ($instanceID <= 0 || !IPS_InstanceExists($instanceID)) {
            return null;
        }

        // OCPPHub-eigener Vorfuehrmodus (01.09.2026, OHUB_IsDemoMode() -
        // Splitter-Property, lehnt echte OCPP-Befehle serverseitig ab).
        // Auch wenn UNSER DemoMode aus ist: zeigt OCPPHub selbst Buttons an,
        // die dort ohnehin nur abgelehnt wuerden, waere das verwirrend
        // ("Start geklickt, nichts passiert") statt einer klaren Aussage.
        // Defense-in-depth analog unserem eigenen zweistufigen Schutz.
        if (($d['transport'] ?? '') === 'ocpp' && function_exists('OHUB_IsDemoMode')) {
            $splitterId = (int) @IPS_GetProperty($instanceID, 'SplitterID');
            if ($splitterId > 0 && @OHUB_IsDemoMode($splitterId)) {
                return null;
            }
        }

        $info = ['instanceID' => $instanceID];

        $enableID = (int) ($d['chargeEnableID'] ?? 0);
        if ($enableID > 0 && IPS_VariableExists($enableID) && (IPS_GetVariable($enableID)['VariableAction'] ?? 0) > 0) {
            $info['enableID'] = $enableID;
            $info['enableValue'] = (bool) GetValueBoolean($enableID);
        }

        $limitID = (int) ($d['currentLimitID'] ?? 0);
        if ($limitID > 0 && IPS_VariableExists($limitID) && (IPS_GetVariable($limitID)['VariableAction'] ?? 0) > 0) {
            $info['limitID'] = $limitID;
            $info['limitValue'] = (int) round(GetValue($limitID));
            $info['minCurrent'] = (int) ($d['minCurrent'] ?? 6);
            $info['maxCurrent'] = (int) ($d['maxCurrent'] ?? 32);
        }

        if (($d['transport'] ?? '') === 'ocpp' && function_exists('OHUBL_ManualStart')) {
            // Kein aktueller Override-Status verfuegbar - DailyOverride ist
            // bei OCPPHub ein internes Attribut, kein oeffentlicher Getter
            // (Stand 30.08.2026). Die Schaltflaeche wirkt trotzdem (Ein/Aus),
            // zeigt aber keinen "ist gerade aktiv"-Zustand an.
            $info['ocppActions'] = true;
        }

        // blockReasonID (31.08.2026, contractVersion 1.2, additiv) - generischer,
        // vom Anbieter interpretierter Klartext, WARUM eine Wallbox einen
        // Ladebefehl gerade ablehnt/blockiert (z.B. OCPP-Reject-Grund). Bereits
        // interpretierter Wert (kein ID-Suffix im Ergebnis), da direkt in der
        // Detailseite angezeigt - jedes Partnermodul (ChargerHub genauso wie
        // OCPPHub) kann das Feld optional befuellen, ohne dass wir hier
        // OCPP-Spezifika kennen muessen (CLAUDE.md Kernprinzip 2).
        $reasonID = (int) ($d['blockReasonID'] ?? 0);
        if ($reasonID > 0 && IPS_VariableExists($reasonID)) {
            $reason = trim((string) GetValue($reasonID));
            if ($reason !== '') {
                $info['blockReason'] = $reason;
            }
        }

        // Nichts Steuerbares gefunden - dann lieber gar kein Panel zeigen
        // als eines ohne Inhalt.
        if (!isset($info['enableID']) && !isset($info['limitID']) && empty($info['ocppActions']) && !isset($info['blockReason'])) {
            return null;
        }
        return $info;
    }

    /**
     * Schalt-Steuerung fuer Aufschachteln-Mitglieder (MeterHubVirtual-
     * Vertrag 1.4, 09.09.2026: "man sieht auf der Detailseite nichts von
     * den Schaltern") - bislang zeigte NUR die Knotenansicht selbst den
     * Schalt-Knopf (updateOuterNode()/attachSwitchHandler() in module.html);
     * die per Klick/langem Druck geoeffnete Detailseite verdeckt genau
     * diesen Knoten vollflaechig und hatte keine eigene Entsprechung.
     * switchID (real schaltbares Einzelmitglied, per EnableAction() an eine
     * echte RequestAction-Variable gebunden) und switchStateID (nur
     * informativer Gruppenzustand 0 aus/1 teilweise/2 an, siehe Kommentar
     * bei updateOuterNode()) werden hier unveraendert durchgereicht wie am
     * Knoten selbst - die eigentliche Aktion laeuft ueber denselben
     * ?switchAction=-Hook (ProcessHookData()), inkl. dessen eigener
     * DemoMode-Sperre serverseitig; hier wird bewusst NICHT zusaetzlich
     * gegen DemoMode geprueft (die Sichtbarkeit des Zustands ist harmlos,
     * nur der schreibende Aufruf ist geschuetzt - identisch zum Verhalten
     * des Schalt-Knopfs am Knoten selbst, der ebenfalls unabhaengig vom
     * Vorfuehrmodus sichtbar bleibt).
     */
    private function SwitchControlInfo(array $d): ?array
    {
        $info = [];
        $switchVid = (int) ($d['switchID'] ?? 0);
        if ($switchVid > 0 && IPS_VariableExists($switchVid) && (IPS_GetVariable($switchVid)['VariableAction'] ?? 0) > 0) {
            $info['switchID'] = $switchVid;
            $info['switchValue'] = (bool) GetValueBoolean($switchVid);
        }
        $stateVid = (int) ($d['switchStateID'] ?? 0);
        if ($stateVid > 0 && IPS_VariableExists($stateVid)) {
            $info['stateValue'] = (int) GetValue($stateVid);
        }
        return count($info) > 0 ? $info : null;
    }

    /**
     * Uebersetzt technische Rohwerte in "was bedeutet das fuer mich"-
     * Kennzahlen (Dietmar, 28.08.2026). Zwei Schichten:
     * 1) GENERISCH, fuer JEDES Geraet mit einer Leistungsreihe gleich
     *    berechnet (Spitzenleistung/Betriebsstunden/Energie des Tages) -
     *    kein Geraetetyp hart verdrahtet, CLAUDE.md Kernprinzip 2.
     * 2) Gezielt je Funktion, wo eine einzelne Zahl im Alltag oder im
     *    Krisenfall (Stromausfall, Evakuierung) tatsaechlich relevant ist:
     *    Batterie-Restlaufzeit, Netzbezug/-einspeisung getrennt, Fahrzeug-
     *    Reichweite. Nur mit tatsaechlich vorhandenen Daten - keine Werte
     *    erfinden/schaetzen, wo die Datengrundlage fehlt (z.B. keine
     *    Kostenanzeige ohne echten Strompreis-Vertrag).
     */
    /**
     * Loest ein generisches 'subMeters'-Feld ([{label,powerID}, ...]) am
     * Geraete-Eintrag zu Live-Werten auf, falls vorhanden - siehe
     * Kommentar bei BuildDetailPayload(). Robust gegen jede Form (fehlendes
     * Feld, kein Array, einzelne kaputte Eintraege) statt einen Fehler zu
     * werfen, da noch KEIN Partnermodul dieses Feld liefert und ein
     * kuenftiges Format daher nicht final feststeht.
     */
    /**
     * Summe der Mitglieder-Verlaeufe fuer einen Gruppenknoten ohne eigene Messung (0.16.0). Leistung: je Zeitpunkt die Summe der
     * vorhandenen Werte (Luecken zaehlen nicht); Energie je Tag: Summe der Mitglieder mit Zaehler. @return array{0:array,1:array} Leistung, Energie
     */
    private function GroupSumFromMembers(array $ms): array
    {
        $power = [];
        foreach ($ms['t'] as $k => $t) {
            $sum = 0.0;
            $any = false;
            foreach ($ms['members'] as $m) {
                if (($m['v'][$k] ?? null) !== null) {
                    $sum += (float) $m['v'][$k];
                    $any = true;
                }
            }
            if ($any) {
                $power[] = [$t, round($sum, 1)];
            }
        }
        $bars = [];
        foreach ($ms['days'] as $di => $day) {
            $sum = 0.0;
            $any = false;
            foreach ($ms['members'] as $m) {
                if (($m['kwh'][$di] ?? null) !== null) {
                    $sum += (float) $m['kwh'][$di];
                    $any = true;
                }
            }
            if ($any) {
                $bars[] = [$day, round($sum, 3)];
            }
        }
        return [$power, ['bars' => $bars, 'unit' => (string) ($ms['unit'] ?? 'kWh'), 'approx' => false, 'name' => '', 'fixedDays' => $ms['fixedDays'] ?? []]];
    }

    private const DETAIL_MEMBER_MAX = 16;

    /**
     * Verlauf je Mitglied eines Gruppenzaehlers fuer die Detailseite (je MPPT-String einer PV-Quelle folgt zuletzt, Dietmar 20.11.2026) (0.14.0, Dietmar 20.11.2026:
     * "jede Schachtelung separiert darstellen ... auch fuer Erzeuger"). Die Seite zeigt "Summe" (wie bisher), "Einzeln" (eine Linie je
     * Mitglied) oder "Gestapelt". Gemeinsame Zeitachse (Vereinigung der 5-Minuten-Punkte), je Mitglied Werte mit Vorzeichen: abgezogene
     * Mitglieder (negativer Faktor) negativ, Netz-Mitglieder wie in MembersForKey() gedreht. Tages-Energie je Mitglied nur aus echten
     * Zaehlern. Hoechstens DETAIL_MEMBER_MAX Mitglieder, der Rest wird nur gezaehlt ('omitted'). null, wenn weniger als zwei Mitglieder.
     */
    private function DetailMemberSeries(string $key, array $d, int $dayStart, int $dayEnd): ?array
    {
        $members = [];
        if (!empty($d['hasMembers'])) {
            foreach ($this->MembersForKey($key) as $m) {
                if ((int) ($m['powerID'] ?? 0) > 0) {
                    $members[] = $m;
                }
            }
        }
        if (count($members) < 2) {
            return null;
        }
        $omitted = max(0, count($members) - self::DETAIL_MEMBER_MAX);
        $members = array_slice($members, 0, self::DETAIL_MEMBER_MAX);

        $byTime = [];
        $grid = [];
        foreach ($members as $i => $m) {
            $sign = ((float) ($m['factor'] ?? 100) < 0 ? -1 : 1) * (($m['function'] ?? '') === 'grid' ? -1 : 1);
            $scale = abs((float) ($m['factor'] ?? 100)) / 100;
            $byTime[$i] = [];
            foreach ($this->DaySeries((int) $m['powerID'], $dayStart, $dayEnd) as [$t, $w]) {
                $byTime[$i][$t] = round($w * $scale * $sign, 1);
                $grid[$t] = true;
            }
        }
        ksort($grid);
        $times = array_keys($grid);

        $days = [];
        $energy = [];
        $unit = '';
        $fixedDays = [];
        foreach ($members as $i => $m) {
            $bars = $this->DailyEnergyBars($this->synthesizeMemberDevice($m, null), $dayStart, false);
            $energy[$i] = [];
            foreach (($bars['bars'] ?? []) as [$day, $kwh]) {
                $energy[$i][$day] = $kwh;
                $days[$day] = true;
            }
            if ($unit === '' && !empty($bars['unit'])) {
                $unit = (string) $bars['unit'];
            }
            foreach (($bars['fixedDays'] ?? []) as $fd) {
                $fixedDays[$fd] = true;
            }
        }
        ksort($days);
        $dayList = array_keys($days);

        $out = [];
        foreach ($members as $i => $m) {
            $sign = ((float) ($m['factor'] ?? 100) < 0) ? -1 : 1;
            $out[] = [
                'label' => (string) ($m['label'] ?? ''),
                'key'   => (string) ($m['key'] ?? ''),
                'sign'  => $sign,
                'deeper' => !empty($m['hasMembers']),
                'v'     => array_map(static function ($t) use ($byTime, $i) { return $byTime[$i][$t] ?? null; }, $times),
                'kwh'   => array_map(static function ($day) use ($energy, $i, $sign) {
                    return isset($energy[$i][$day]) ? round($energy[$i][$day] * $sign, 3) : null;
                }, $dayList),
            ];
        }
        return ['t' => $times, 'days' => $dayList, 'unit' => ($unit !== '' ? $unit : 'kWh'), 'omitted' => $omitted, 'fixedDays' => array_keys($fixedDays), 'members' => $out];
    }

    private function ResolveSubMeters(array $d): array
    {
        $raw = $d['subMeters'] ?? null;
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $vid = (int) ($entry['powerID'] ?? 0);
            if ($vid <= 0 || !IPS_VariableExists($vid)) {
                continue;
            }
            $out[] = [
                'label' => (string) ($entry['label'] ?? IPS_GetName($vid)),
                'value' => GetValueFormatted($vid),
                'powerW' => (float) GetValue($vid),
            ];
        }
        return $out;
    }

    /**
     * Kosten je Ladesitzung (13.09.2026, Auftrag EMS/Dietmar: "die
     * TATSAECHLICHEN Kosten, auch bei dynamischem Stromtarif"). Letzte 7
     * Tage bis zum gewaehlten Tag, je 5-Minuten-Punkt:
     * - Sitzung = zusammenhaengend > 100 W, Pausen bis 30 min gehoeren dazu
     *   (generisch aus der Wallbox-Leistung - klappt auch fuer eine Wallbox,
     *   die nur ueber einen Zaehler kommt).
     * - Netzanteil ANTEILIG: Netzbezug / gesamter Hausverbrauch desselben
     *   Punkts (Verbrauch = PV - Netz + Batterie, Kachel-Konvention) - die
     *   Wallbox wird weder beim Netz- noch beim Eigenstrom bevorzugt.
     * - Kosten = Netzanteil x Bezugspreis des Zeitpunkts (SessionPriceResolver,
     *   NIE der Boersenpreis). Eigenstrom zaehlt 0 EUR, separat die
     *   entgangene Einspeiseverguetung.
     * Batteriestrom ist als Eigenstrom mit 0 EUR bewertet und wird nur
     * gekennzeichnet (bei vorheriger Netzladung eigentlich nicht gratis -
     * Bewertung mit Einstandspreis spaeter ueber EMS).
     */
    /**
     * Leistungsquellen fuer die Ladesitzungen: bei einem Sammelknoten
     * (Aufschachteln, z. B. MeterHubVirtual "Ladestation" aus WB 1 + WB 2)
     * die Summe der positiven Mitglieder statt der Summenleistung des
     * Knotens selbst - Live-Fund 13.09.2026: die Summenleistung des
     * virtuellen Zaehlers stand dauerhaft auf 0, obwohl WB 2 geladen hat.
     */
    private function SessionPowerIDs(string $key, array $d, int $powerID): array
    {
        if (!empty($d['hasMembers'])) {
            $ids = [];
            foreach ($this->MembersForKey($key) as $m) {
                $pid = (int) ($m['powerID'] ?? 0);
                if ($pid > 0 && (float) ($m['factor'] ?? 100) > 0) {
                    $ids[$pid] = true;
                }
            }
            if (count($ids) > 0) {
                return array_keys($ids);
            }
        }
        return [$powerID];
    }

    /**
     * DaySeries() ueber mehrere Tage, TAGEWEISE abgefragt: AC_GetAggregatedValues
     * bricht bei haeufig schreibenden Variablen ueber 7 Tage mit "Zu viele
     * Werte (>50000)" ab und liefert false - Live-Fund 13.09.2026: die
     * Batterie-Leistung fiel dadurch still aus den Ladesitzungen, naechtliches
     * Batterieladen wurde voll als Netzstrom gerechnet. DST-Regel: Tages-
     * grenzen ueber strtotime('+1 day').
     */
    private function RangeSeries(int $vid, int $from, int $to, float $maxW = 0.0): array
    {
        $out = [];
        for ($d = $from; $d < $to; $d = $next) {
            $next = min($to, strtotime('+1 day', strtotime('today', $d)));
            foreach ($this->DaySeries($vid, $d, $next, $maxW) as $p) {
                $out[] = $p;
            }
        }
        return $out;
    }

    /**
     * Sitzungszaehler der Wallboxen (sessionEnergyID, ChargerHub-Vertrag 1.10: Energie der laufenden Sitzung in kWh, springt je Sitzung zurueck):
     * [powerID => sessionEnergyID]. Quelle sind alle Geraete mit beiden Feldern, auch die beim Aufschachteln ausgeblendeten ChargerHub-Wallboxen.
     */
    /**
     * Grid Rewards am Werk (Dietmar, 08.11.2026: "im Energiefluss fuer die Wallbox einen Hinweis geben, wenn Grid Rewards am Werk sind"):
     * TIBBERGR_GetActiveControls() (Vertrag 1.0) nennt die Fahrzeuge, die Tibber GERADE steuert (Grid Reward aktiv). Tibber kennt aber nur das Fahrzeug,
     * nicht unsere Wallbox - die Zuordnung ist deshalb bewusst vorsichtig: zuerst die Wallboxen, deren Regler laut ChargerHub (controlOwner) Tibber ist,
     * sonst die EINE gerade ladende Wallbox; bei mehreren Kandidaten gibt es keinen Hinweis (lieber nichts als die falsche Wallbox).
     * Rueckgabe: Leistungsvariable der Wallbox => ['since' => Unix, 'text' => Klartext]. Reine Anzeige, ohne Tibber-Modul leer.
     */
    private function GridRewardWallboxes(array $devices): array
    {
        if (!function_exists('TIBBERGR_GetActiveControls') || $this->readBoolProperty('DemoIsolated', false)) {
            return [];
        }
        $tid = $this->TibberInstanceID();
        if ($tid <= 0) {
            return [];
        }
        try {
            $ctl = @TIBBERGR_GetActiveControls($tid);
        } catch (\Throwable $e) {
            return [];
        }
        $active = [];
        foreach ((is_array($ctl) ? $ctl : []) as $c) {
            if (is_array($c) && ($c['type'] ?? '') === 'vehicle' && !empty($c['valid'])) {
                $active[] = $c;
            }
        }
        if (count($active) === 0) {
            return [];
        }
        $tibberOwned = [];
        $charging = [];
        foreach ($devices as $d) {
            if (!is_array($d) || $this->normalizeDeviceCategory((string) ($d['function'] ?? '')) !== 'wallbox') {
                continue;
            }
            $pid = (int) (!empty($d['usingFallback']) ? ($d['fallbackPowerID'] ?? 0) : ($d['powerID'] ?? 0));
            if ($pid <= 0) {
                continue;
            }
            $owner = '';
            if (($d['source'] ?? '') === 'chargerhub' && (int) ($d['instanceID'] ?? 0) > 0 && function_exists('CHUB_GetFunctions')) {
                try {
                    $es = @CHUB_GetFunctions((int) $d['instanceID']);
                } catch (\Throwable $e) {
                    $es = [];
                }
                foreach ((is_array($es) ? $es : []) as $e) {
                    if (is_array($e) && (int) ($e['powerID'] ?? 0) === $pid) {
                        $owner = (string) ($e['controlOwner'] ?? '');
                        break;
                    }
                }
            }
            if ($owner === 'tibber') {
                $tibberOwned[] = $pid;
            }
            $tmp = $d;
            if ((float) $this->resolvePowerValue($tmp) >= 100.0) {
                $charging[] = $pid;
            }
        }
        $targets = count($tibberOwned) > 0 ? $tibberOwned : (count($charging) === 1 ? $charging : []);
        if (count($targets) === 0) {
            return [];
        }
        $since = min(array_map(static function ($c) { return (int) ($c['since'] ?? time()); }, $active));
        $text = implode(' · ', array_map(static function ($c) {
            $n = trim((string) ($c['name'] ?? ''));
            return ($n !== '' ? $n . ': ' : '') . (string) ($c['reason'] ?? NRGDASH_Text::t('Grid Reward active'));
        }, $active));
        $out = [];
        foreach ($targets as $pid) {
            $out[$pid] = ['since' => $since, 'text' => $text];
        }
        return $out;
    }

    /**
     * Regelung und Plan je Wallbox fuer die Detailseite (ChargerHub CHUB_GetFunctions 1.9-1.12): controlOwner/Source/Reason/Since (wer regelt,
     * warum, seit wann), planInfoID (Plantext, vom EMS befuellt), chargingStateID ("Laedt"), stateID (Ladestatus), errorCodeID. Gelesen wird frisch
     * aus dem Vertrag (nicht aus dem Geraete-Cache), Zuordnung ueber die Leistungsvariable wie bei der Fahrzeug-Zuordnung - auch fuer die beim
     * Aufschachteln ausgeblendeten ChargerHub-Wallboxen. Reine Anzeige. Rueckgabe: Liste je Wallbox oder null.
     */
    private function WallboxStatusInfo(string $key, array $d, int $powerID): ?array
    {
        if (!function_exists('CHUB_GetFunctions')) {
            return null;
        }
        $scope = array_flip(array_map('intval', $this->SessionPowerIDs($key, $d, $powerID)));
        $abs = json_decode((string) $this->ReadAttributeString('AbsorbedWallboxes'), true);
        $cand = array_merge($this->GetDevices(), is_array($abs) ? $abs : []);
        $inst = [];
        foreach ($cand as $c) {
            $pid = (int) ($c['powerID'] ?? 0);
            $iid = (int) ($c['instanceID'] ?? 0);
            if ($pid > 0 && isset($scope[$pid]) && $iid > 0 && ($c['source'] ?? '') === 'chargerhub') {
                $inst[$iid] = true;
            }
        }
        $owners = ['none' => NRGDASH_Text::t('No control'), 'ems' => 'EMS', 'surplus' => NRGDASH_Text::t('PV surplus'), 'goe-controller' => NRGDASH_Text::t('go-e controller'), 'tibber' => 'Tibber',
                   'p14a' => '§ 14a', 'marketer' => NRGDASH_Text::t('Direct marketer'), 'other' => NRGDASH_Text::t('Other')];
        $val = static function (int $id): ?string {
            return ($id > 0 && IPS_VariableExists($id)) ? trim((string) GetValueFormatted($id)) : null;
        };
        $grMap = $this->GridRewardWallboxes($cand);
        $out = [];
        foreach (array_keys($inst) as $iid) {
            try {
                $entries = @CHUB_GetFunctions((int) $iid);
            } catch (\Throwable $e) {
                continue;
            }
            foreach ((is_array($entries) ? $entries : []) as $e) {
                if (!is_array($e) || !isset($scope[(int) ($e['powerID'] ?? 0)])) {
                    continue;
                }
                $err = null;
                $eid = (int) ($e['errorCodeID'] ?? 0);
                if ($eid > 0 && IPS_VariableExists($eid) && (float) GetValue($eid) != 0.0) {
                    $err = $val($eid);
                }
                $ow = (string) ($e['controlOwner'] ?? '');
                $ctl = null;
                if (!$this->readBoolProperty('DemoMode', false) && ($ec = $this->EmsWallboxControls((int) ($e['powerID'] ?? 0))) !== null) {
                    [, $emsN, $ev] = $ec;
                    $ctl = ['emsControls' => (bool) ($ec[3] ?? true), 'emsMode' => (string) ($ec[4] ?? '')];
                    $wk = $this->EmsWeekTargets((int) $emsN);
                    if ($wk !== null) {
                        $ctl['week'] = $wk;
                    }
                    if (isset($ev['mode'])) {
                        $ctl['mode'] = ['value' => (int) GetValue($ev['mode']), 'options' => $this->VariableOptions($ev['mode'])];
                    }
                    if (isset($ev['kwh'])) {
                        $pres = @IPS_GetVariablePresentation($ev['kwh']);
                        $ctl['kwh'] = ['value' => (float) GetValue($ev['kwh']), 'min' => (float) ($pres['MIN'] ?? 0), 'max' => (float) ($pres['MAX'] ?? 100), 'step' => (float) ($pres['STEP_SIZE'] ?? 0.5)];
                    }
                    if (isset($ev['time'])) {
                        $ctl['time'] = ['value' => (string) GetValue($ev['time'])];
                    }
                    if (isset($ev['command'])) {
                        $ctl['command'] = ['options' => array_values(array_filter($this->VariableOptions($ev['command']), static function ($o) { return (int) $o[0] !== 0; }))];
                    }
                }
                // Steuerhoheit umstellen (ChargerHub-Funktionen CHUB_GetManagedByOptions/CHUB_SetManagedBy - erscheint nur, wenn beide existieren)
                $mb = null;
                if (!$this->readBoolProperty('DemoMode', false) && function_exists('CHUB_GetManagedByOptions') && function_exists('CHUB_SetManagedBy')) {
                    try {
                        $mo = @CHUB_GetManagedByOptions((int) $iid);
                    } catch (\Throwable $x) {
                        $mo = null;
                    }
                    if (is_array($mo) && count($mo) > 0) {
                        $opts = [];
                        foreach ($mo as $o) {
                            if (is_array($o) && isset($o['value'])) {
                                $opts[] = [(string) $o['value'], (string) ($o['label'] ?? $o['value'])];
                            }
                        }
                        $cur = (string) ($e['managedBy'] ?? '');
                        if (count($opts) > 0) {
                            $mb = ['value' => $cur, 'options' => $opts];
                        }
                    }
                }
                $out[] = [
                    'powerID'  => (int) ($e['powerID'] ?? 0),
                    'managedBy' => $mb,
                    'ctl'      => $ctl,
                    'label'    => (string) ($e['label'] ?? NRGDASH_Text::t('Wallbox')),
                    'owner'    => $ow !== '' ? ($owners[$ow] ?? $ow) : null,
                    'reason'   => isset($e['controlReason']) ? (string) $e['controlReason'] : null,
                    'since'    => isset($e['controlSince']) ? (int) $e['controlSince'] : null,
                    'plan'     => $val((int) ($e['planInfoID'] ?? 0)),
                    'charging' => $val((int) ($e['chargingStateID'] ?? 0)),
                    'state'    => $val((int) ($e['stateID'] ?? 0)),
                    'error'    => $err,
                    'gridReward' => $grMap[(int) ($e['powerID'] ?? 0)] ?? null,
                ];
            }
        }
        return count($out) > 0 ? $out : null;
    }

    /**
     * EMS-Bedienvariablen einer Wallbox (EMS ab 0.85.0, je aktiver Wallbox n: EMS_WBn_ChargeMode/TargetKwh/TargetTime/Command, bedienbar per
     * RequestAction). Welche EMS-Wallbox n zur ChargerHub-Wallbox mit dieser Leistungsvariable gehoert, sagt das EMS nicht oeffentlich; die
     * Zuordnung laeuft deshalb ueber den Plantext: das EMS schreibt ihn je Wallbox n per CHUB_SetPlanInfo an den Ladepunkt, bei uns muss
     * planInfoID-Text genau EINER EMS_WBn_Plan-Variable entsprechen. Ist das nicht eindeutig (zwei gleiche Texte, kein EMS, kein Text), gibt es
     * keine Bedienung - lieber nichts als die falsche Wallbox. Rueckgabe [emsInstance, n, [feld => variablenID]] oder null.
     */
    private function EmsWallboxControls(int $powerID): ?array
    {
        if ($powerID <= 0 || !function_exists('CHUB_GetFunctions')) {
            return null;
        }
        $ems = $this->pickSingleActiveInstance(@IPS_GetInstanceListByModuleID(NRGDASH_GUID_EMS));
        if ($ems <= 0) {
            return null;
        }
        // Verbindliche Zuordnung (EMS ab 0.91.0, EMS_GetWallboxes): das EMS nennt je Wallbox n die Leistungsvariable, die Bedienvariablen und
        // ob es sie wirklich regelt (emsControls). Nur wenn die Funktion fehlt oder keine eindeutige Zeile liefert, gilt der Plantext-Rueckfall.
        if (function_exists('EMS_GetWallboxes')) {
            $r = null;
            try {
                $r = @EMS_GetWallboxes($ems);
            } catch (\Throwable $e) {
                $r = null;
            }
            if (is_string($r)) {
                $r = json_decode($r, true);
            }
            if (is_array($r) && is_array($r['wallboxes'] ?? null)) {
                $hit = [];
                foreach ($r['wallboxes'] as $w) {
                    if (is_array($w) && (int) ($w['powerID'] ?? 0) === $powerID) {
                        $hit[] = $w;
                    }
                }
                if (count($hit) !== 1) {
                    // Rueckgriff ueber die Instanz: gleich instanceID oder controlInstanceID; eine im EMS gewaehlte configuredInstanceID geht vor
                    $hit = [];
                    $abs0 = json_decode((string) $this->ReadAttributeString('AbsorbedWallboxes'), true);
                    $mine = [];
                    foreach (array_merge($this->GetDevices(), is_array($abs0) ? $abs0 : []) as $c) {
                        if ((int) ($c['powerID'] ?? 0) === $powerID && (int) ($c['instanceID'] ?? 0) > 0) {
                            $mine[] = (int) $c['instanceID'];
                        }
                    }
                    foreach ($r['wallboxes'] as $w) {
                        if (!is_array($w)) {
                            continue;
                        }
                        $cfg = (int) ($w['configuredInstanceID'] ?? 0);
                        $ids = $cfg > 0 ? [$cfg] : [(int) ($w['instanceID'] ?? 0), (int) ($w['controlInstanceID'] ?? 0)];
                        if (array_intersect($mine, $ids) !== []) {
                            $hit[] = $w;
                        }
                    }
                }
                if (count($hit) === 1) {
                    $w = $hit[0];
                    $vars = [];
                    foreach (['mode' => 'chargeMode', 'kwh' => 'targetKwh', 'time' => 'targetTime', 'command' => 'command'] as $field => $k) {
                        $vid = (int) (($w['variables'] ?? [])[$k] ?? 0);
                        if ($vid > 0 && IPS_VariableExists($vid) && (IPS_GetVariable($vid)['VariableAction'] ?? 0) > 0) {
                            $vars[$field] = $vid;
                        }
                    }
                    return (int) ($w['n'] ?? 0) > 0 && count($vars) > 0 ? [$ems, (int) $w['n'], $vars, !empty($w['emsControls']), (string) ($w['mode'] ?? '')] : null;
                }
            }
        }
        $abs = json_decode((string) $this->ReadAttributeString('AbsorbedWallboxes'), true);
        $plan = null;
        foreach (array_merge($this->GetDevices(), is_array($abs) ? $abs : []) as $c) {
            if ((int) ($c['powerID'] ?? 0) !== $powerID || ($c['source'] ?? '') !== 'chargerhub' || (int) ($c['instanceID'] ?? 0) <= 0) {
                continue;
            }
            try {
                $entries = @CHUB_GetFunctions((int) $c['instanceID']);
            } catch (\Throwable $e) {
                return null;
            }
            foreach ((is_array($entries) ? $entries : []) as $e) {
                if ((int) ($e['powerID'] ?? 0) === $powerID) {
                    $pid = (int) ($e['planInfoID'] ?? 0);
                    $plan = ($pid > 0 && IPS_VariableExists($pid)) ? trim((string) GetValue($pid)) : null;
                }
            }
            break;
        }
        if ($plan === null || $plan === '') {
            return null;
        }
        $matches = [];
        for ($n = 1; $n <= 8; $n++) {
            $vid = @IPS_GetObjectIDByIdent('EMS_WB' . $n . '_Plan', $ems);
            if ($vid && IPS_VariableExists($vid) && trim((string) GetValue($vid)) === $plan) {
                $matches[] = $n;
            }
        }
        if (count($matches) !== 1) {
            return null;
        }
        $n = $matches[0];
        $vars = [];
        foreach (['mode' => 'ChargeMode', 'kwh' => 'TargetKwh', 'time' => 'TargetTime', 'command' => 'Command'] as $field => $ident) {
            $vid = @IPS_GetObjectIDByIdent('EMS_WB' . $n . '_' . $ident, $ems);
            if ($vid && IPS_VariableExists($vid) && (IPS_GetVariable($vid)['VariableAction'] ?? 0) > 0) {
                $vars[$field] = (int) $vid;
            }
        }
        return count($vars) > 0 ? [$ems, $n, $vars, true] : null;
    }

    /**
     * Wochen-Frist je EMS-Wallbox (EMS ab 0.92.0, Vertrag EMS_GetWeekTargets 1.0): je Wochentag (1 = Montag .. 7 = Sonntag) eine Uhrzeit oder
     * leer (= keine Frist) und ein optionales Ladeziel (0 = einheitliches Ladeziel). null, wenn die Funktion fehlt oder keine gueltige Antwort kommt.
     */
    private function EmsWeekTargets(int $n): ?array
    {
        if ($n < 1 || $n > 2 || !function_exists('EMS_GetWeekTargets')) {
            return null;
        }
        $ems = $this->pickSingleActiveInstance(@IPS_GetInstanceListByModuleID(NRGDASH_GUID_EMS));
        if ($ems <= 0) {
            return null;
        }
        try {
            $r = @EMS_GetWeekTargets($ems, $n);
        } catch (\Throwable $e) {
            return null;
        }
        if (is_string($r)) {
            $r = json_decode($r, true);
        }
        if (!is_array($r) || isset($r['ok']) && $r['ok'] === false || empty($r['days']) || !is_array($r['days'])) {
            return null;
        }
        $days = [];
        foreach ($r['days'] as $d) {
            if (is_array($d) && isset($d['day'])) {
                $days[] = ['day' => (int) $d['day'], 'label' => (string) ($d['label'] ?? ''), 'time' => (string) ($d['time'] ?? ''), 'kwh' => (float) ($d['kwh'] ?? 0)];
            }
        }
        if (count($days) !== 7) {
            return null;
        }
        return ['revision' => (string) ($r['revision'] ?? ''), 'active' => !empty($r['active']), 'days' => $days,
                'targetKwh' => (float) ($r['targetKwh'] ?? 0), 'targetTime' => (string) ($r['targetTime'] ?? '')];
    }

    /** Auswahlliste einer Variable (Darstellung "Aufzaehlung" oder Profil): [[wert, beschriftung], ...]. */
    private function VariableOptions(int $vid): array
    {
        $out = [];
        try {
            $pres = @IPS_GetVariablePresentation($vid);
            $opts = is_array($pres) && isset($pres['OPTIONS']) ? json_decode((string) $pres['OPTIONS'], true) : null;
            foreach ((is_array($opts) ? $opts : []) as $o) {
                if (isset($o['Value'])) {
                    $out[] = [$o['Value'], (string) ($o['Caption'] ?? $o['Value'])];
                }
            }
        } catch (\Throwable $e) {
        }
        if (!$out) {
            $v = IPS_GetVariable($vid);
            $profile = ($v['VariableCustomProfile'] ?? '') !== '' ? $v['VariableCustomProfile'] : ($v['VariableProfile'] ?? '');
            if ($profile !== '' && IPS_VariableProfileExists($profile)) {
                foreach (IPS_GetVariableProfile($profile)['Associations'] as $a) {
                    $out[] = [$a['Value'], (string) $a['Name']];
                }
            }
        }
        return $out;
    }

    private function SessionCounterMap(): array
    {
        $map = [];
        $rows = $this->GetDevices();
        $abs = json_decode((string) $this->ReadAttributeString('AbsorbedWallboxes'), true);
        foreach (array_merge(is_array($rows) ? $rows : [], is_array($abs) ? $abs : []) as $d) {
            $pid = (int) ($d['powerID'] ?? 0);
            $cid = (int) ($d['sessionEnergyID'] ?? 0);
            if ($pid > 0 && $cid > 0 && IPS_VariableExists($cid)) {
                $map[$pid] = $cid;
            }
        }
        return $map;
    }

    /**
     * Plausibilisiert die berechnete Sitzungsenergie gegen den eigenen Sitzungszaehler der Wallbox(en) (ChargerHub-Fund 24.10.2026: ein Fehlwert
     * der Leistung ergab 288 kWh in 5 h bei einem Zaehler von 13,89 kWh). Je Sitzung: Zuwachs des Zaehlers im Zeitraum (Stand am Ende minus Stand
     * davor, Rueckspruenge als neues Segment), Summe ueber alle Wallboxen mit Zaehler. Weichen beide um mehr als 1 kWh UND mehr
     * als 25 % ab, steht 'counterKwh' dabei und 'suspect' = true - gerechnet wird weiter mit unserer Energie, die Anzeige warnt. Ohne Zaehler,
     * ohne Archivierung oder bei nicht allen Wallboxen mit Zaehler: keine Pruefung (kein Fehlalarm).
     */
    private function CheckSessionsAgainstCounter(array $list, array $wbPowerIDs): array
    {
        $arch = $this->ArchiveID();
        $map = $this->SessionCounterMap();
        if ($arch <= 0 || count($list) === 0) {
            return $list;
        }
        $cids = [];
        foreach ($wbPowerIDs as $pid) {
            if (!isset($map[(int) $pid])) {
                return $list;   // eine Wallbox ohne Zaehler: Summe waere unvollstaendig
            }
            $cids[(int) $map[(int) $pid]] = true;
        }
        $cids = array_keys($cids);
        foreach ($cids as $cid) {
            if (!@AC_GetLoggingStatus($arch, $cid)) {
                return $list;
            }
        }
        foreach ($list as $i => $x) {
            $sum = 0.0;
            foreach ($cids as $cid) {
                // ZUWACHS des Zaehlers im Zeitraum, nicht sein hoechster Stand: der go-e-Sitzungszaehler zaehlt ab dem ANSTECKEN, ein frueherer
                // Ladeblock derselben Anstecksitzung steht schon darauf (ChargerHub-Fund: 2,36 kWh vor dem Block, 2,97 danach = 0,61 kWh).
                // Ausgangsstand = letzter Wert VOR dem Zeitraum (ohne: 0). Springt der Zaehler nach unten (neue Anstecksitzung), beginnt ein
                // neues Segment: dessen Stand zaehlt als Zuwachs ab 0.
                $before = @AC_GetLoggedValues($arch, $cid, 0, (int) $x['start'], 1);
                $prev = (is_array($before) && count($before) > 0) ? (float) $before[0]['Value'] : 0.0;
                $rows = @AC_GetLoggedValues($arch, $cid, (int) $x['start'], (int) $x['end'] + 300, 0);
                $rows = is_array($rows) ? $rows : [];
                usort($rows, static function ($a, $b) { return (int) $a['TimeStamp'] <=> (int) $b['TimeStamp']; });
                foreach ($rows as $r) {
                    $v = (float) $r['Value'];
                    $sum += ($v >= $prev) ? ($v - $prev) : $v;
                    $prev = $v;
                }
            }
            if ($sum <= 0.0) {
                continue;   // kein Zaehlerwert in diesem Zeitraum
            }
            $list[$i]['counterKwh'] = round($sum, 2);
            $dev = abs((float) $x['kwh'] - $sum);
            $list[$i]['suspect'] = ($dev > 1.0 && $dev > 0.25 * $sum);
        }
        return $list;
    }

    private function ChargingSessions(array $wbPowerIDs, int $dayStart): array
    {
        $from = strtotime('-6 day', $dayStart);
        $to = min(time(), strtotime('+1 day', $dayStart));
        $sum = [];
        foreach ($wbPowerIDs as $pid) {
            foreach ($this->RangeSeries((int) $pid, $from, $to, self::WALLBOX_MAX_W) as [$ms, $w]) {
                $sum[(int) $ms] = ($sum[(int) $ms] ?? 0.0) + max(0.0, (float) $w);
            }
        }
        $wb = [];
        foreach ($sum as $ms => $w) {
            $wb[] = [$ms, $w];
        }
        $grid = [];
        $pv = [];
        $bat = [];
        $all = $this->GetDevices();
        $gi = $this->primaryGridDevice($all);
        foreach ($all as $i => $dev) {
            $fn = (string) ($dev['function'] ?? '');
            if (!in_array($fn, ['grid', 'pv', 'battery'], true) || ($fn === 'grid' && $i !== $gi)) {
                continue;
            }
            // Fuer den RUECKBLICK zaehlt, welche Quelle ARCHIVIERT ist, nicht
            // welche gerade live frisch ist (resolvePowerValue() weicht bei
            // einem gerade veralteten Wert auf die Ersatzquelle aus - fehlt
            // die, blieb die Reihe leer: Live-Fund 13.09.2026, Batterie fehlte,
            // naechtliches Batterieladen wurde voll als Netzstrom gerechnet).
            $pid = (int) ($dev['powerID'] ?? 0);
            $sign = (int) ($dev['powerSign'] ?? 1);
            $arch = $this->ArchiveID();
            $fb = (int) ($dev['fallbackPowerID'] ?? 0);
            if (($pid <= 0 || $arch <= 0 || !IPS_VariableExists($pid) || !AC_GetLoggingStatus($arch, $pid)) && $fb > 0) {
                $pid = $fb;
                $sign = (int) ($dev['fallbackPowerSign'] ?? 1);
            }
            foreach ($this->RangeSeries($pid, $from, $to) as [$ms, $w]) {
                $ts = intdiv((int) $ms, 1000);
                $w = (float) $w * $sign;
                if ($fn === 'grid') {
                    $grid[$ts] = $w;
                } elseif ($fn === 'pv') {
                    $pv[$ts] = ($pv[$ts] ?? 0.0) + $w;
                } else {
                    $bat[$ts] = ($bat[$ts] ?? 0.0) + $w;
                }
            }
        }
        [$priceAt, $sourceText] = $this->SessionPriceResolver($from, $to);
        // Einstandspreis des Batteriestroms (EMS 0.38.0, Vertrag 'batterycost'
        // 1.0): je Viertelstunde aus der History, null = unbekannt (dann
        // bleibt der Batterieanteil wie bisher 0 EUR und gekennzeichnet).
        $batCostAt = null;
        $batterySettled = null;
        if (function_exists('EMS_GetBatteryCostHistory')) {
            $ems = $this->pickSingleActiveInstance(@IPS_GetInstanceListByModuleID(NRGDASH_GUID_EMS));
            if ($ems > 0) {
                try {
                    $bh = @EMS_GetBatteryCostHistory($ems, $from, $to);
                    $bc = function_exists('EMS_GetBatteryCost') ? @EMS_GetBatteryCost($ems) : null;
                } catch (\Throwable $e) {
                    $bh = null;
                    $bc = null;
                }
                if (is_string($bh)) {
                    $bh = json_decode($bh, true);
                }
                if (is_string($bc)) {
                    $bc = json_decode($bc, true);
                }
                if (is_array($bc) && isset($bc['eingeschwungen'])) {
                    $batterySettled = (bool) $bc['eingeschwungen'];
                }
                $bSlots = [];
                foreach ((is_array($bh) ? ($bh['slots'] ?? []) : []) as $s) {
                    if (is_array($s) && isset($s['start'], $s['end']) && ($s['einstandCt'] ?? null) !== null) {
                        $bSlots[] = [(int) $s['start'], (int) $s['end'], (float) $s['einstandCt']];
                    }
                }
                if (count($bSlots) > 0) {
                    $batCostAt = function (int $ts) use ($bSlots): ?float {
                        foreach ($bSlots as [$a, $b, $c]) {
                            if ($ts >= $a && $ts < $b) {
                                return $c;
                            }
                        }
                        return null;
                    };
                }
            }
        }
        $list = self::computeSessions($wb, $grid, $pv, $bat, $priceAt, $this->FeedInTariffCt(), time(), $batCostAt);
        $list = $this->CheckSessionsAgainstCounter($list, $wbPowerIDs);
        return [
            'list' => $list,
            'priceSourceText' => $sourceText,
            'batterySettled' => $batterySettled,
        ];
    }

    /**
     * Bezugspreis (brutto, ct/kWh) je Zeitpunkt fuer die Ladesitzungen:
     * fester Preis aus dem Formular, sonst Tibber (aktuelle Kurve, fuer
     * vergangene Tage das Archiv von "CurrentPrice" in EUR/kWh, ein Wert gilt
     * hoechstens 12 h), sonst BDEW-Naeherung. Ersatzweg, bis EMS einen
     * Bezugstarif-Vertrag liefert. Rueckgabe [callable(int): ?[ct, quelle], Text].
     */
    private function SessionPriceResolver(int $from, int $to): array
    {
        // Bevorzugt aus dem EMS (EMS_GetPurchasePriceHistory, Vertrag
        // 'purchaseprice' 1.0, EMS 0.37.0): Bezugspreis aus einer Hand -
        // Tibber inkl. Archiv, Festpreis mit Aenderungshistorie, eigene
        // Preisvariable. priceCt null = unbekannt (-> Kosten unvollstaendig).
        // Nur ohne EMS bzw. bei tarifart 'keiner' greift unser Ersatzweg.
        $own = $this->OwnPurchasePrices();
        if ($own) {
            $first = $own[0][1];
            $last = $own[count($own) - 1][1];
            $txt = count($own) > 1
                ? NRGDASH_Text::t('own import price %s ct/kWh (with price changes from date)', self::numFmt($last, 2))
                : NRGDASH_Text::t('own import price %s ct/kWh', self::numFmt($last, 2));
            return [
                function (int $ts) use ($own): ?array {
                    $p = $this->OwnPurchasePriceAt($own, $ts);
                    return $p === null ? null : [$p, 'fest'];
                },
                $txt,
            ];
        }
        if (function_exists('EMS_GetPurchasePriceHistory')) {
            $ems = $this->pickSingleActiveInstance(@IPS_GetInstanceListByModuleID(NRGDASH_GUID_EMS));
            if ($ems > 0) {
                try {
                    $h = @EMS_GetPurchasePriceHistory($ems, $from, $to);
                } catch (\Throwable $e) {
                    $h = null;
                }
                if (is_string($h)) {
                    $h = json_decode($h, true);
                }
                if (is_array($h) && ($h['tarifart'] ?? 'keiner') !== 'keiner' && !empty($h['slots'])) {
                    $emsSlots = [];
                    foreach ($h['slots'] as $s) {
                        if (is_array($s) && isset($s['start'], $s['end'])) {
                            $emsSlots[] = [(int) $s['start'], (int) $s['end'],
                                ($s['priceCt'] ?? null) === null ? null : (float) $s['priceCt']];
                        }
                    }
                    $names = ['tibber' => 'Tibber', 'fest' => NRGDASH_Text::t('fixed tariff'), 'variable' => NRGDASH_Text::t('price variable')];
                    return [
                        function (int $ts) use ($emsSlots): ?array {
                            foreach ($emsSlots as [$a, $b, $p]) {
                                if ($ts >= $a && $ts < $b) {
                                    return $p === null ? null : [$p, 'ems'];
                                }
                            }
                            return null;
                        },
                        NRGDASH_Text::t('Import price from the EMS (%s), per quarter-hour', $names[$h['tarifart']] ?? (string) $h['tarifart']),
                    ];
                }
            }
        }
        $fixed = $this->readFloatProperty('PurchasePriceCt', 0.0);
        if ($fixed > 0) {
            return [
                function (int $ts) use ($fixed) { return [$fixed, 'fest']; },
                NRGDASH_Text::t('fixed import price %s ct/kWh', self::numFmt($fixed, 2)),
            ];
        }
        $curve = [];
        $bdew = [];
        foreach ($this->RealPriceSlotsForRange($from, $to) as $s) {
            if (!empty($s['approx'])) {
                $bdew[] = $s;
            } else {
                $curve[] = $s;
            }
        }
        $arch = [];
        $tid = $this->TibberInstanceID();
        $aid = $this->ArchiveID();
        if ($tid > 0 && $aid > 0) {
            $vid = @IPS_GetObjectIDByIdent('CurrentPrice', $tid);
            if ($vid && IPS_VariableExists($vid) && @AC_GetLoggingStatus($aid, $vid)) {
                $rows = @AC_GetLoggedValues($aid, $vid, $from - 43200, $to, 0);
                foreach ((is_array($rows) ? $rows : []) as $r) {
                    $arch[] = [(int) $r['TimeStamp'], (float) $r['Value'] * 100];
                }
                usort($arch, function ($a, $b) { return $a[0] <=> $b[0]; });
            }
        }
        $priceAt = function (int $ts) use ($curve, $arch, $bdew): ?array {
            foreach ($curve as $s) {
                if ($ts >= (int) $s['start'] && $ts < (int) $s['end']) {
                    return [(float) $s['price'], 'tibber'];
                }
            }
            $val = null;
            foreach ($arch as [$t, $v]) {
                if ($t > $ts) {
                    break;
                }
                $val = ($ts - $t <= 43200) ? $v : null;
            }
            if ($val !== null) {
                return [$val, 'tibber'];
            }
            foreach ($bdew as $s) {
                if ($ts >= (int) $s['start'] && $ts < (int) $s['end']) {
                    return [(float) $s['price'], 'bdew'];
                }
            }
            return null;
        };
        if (count($curve) > 0 || count($arch) > 0) {
            $text = count($bdew) > 0
                ? NRGDASH_Text::t('Tibber, per quarter-hour; gaps approximated with the BDEW household average')
                : NRGDASH_Text::t('Tibber, per quarter-hour');
        } else {
            $text = count($bdew) > 0 ? NRGDASH_Text::t('BDEW household average as an approximation') : NRGDASH_Text::t('no import price available');
        }
        return [$priceAt, $text];
    }

    /**
     * Reiner Rechenkern der Ladesitzungen (ohne IPS-Zugriffe, deshalb
     * statisch und separat pruefbar). Reihen als [ms, W] (Wallbox) bzw.
     * [ts => W] (Netz/PV/Batterie, Kachel-Konvention: Netz + = Einspeisung,
     * Batterie + = Entladen). Neueste Sitzung zuerst, hoechstens 10.
     */
    private static function computeSessions(array $wb, array $grid, array $pv, array $bat, callable $priceAt, float $feedInCt, int $now, ?callable $batCostAt = null): array
    {
        // $batCostAt (13.09.2026, EMS 0.38.0 batterycost): Einstandspreis
        // (ct/kWh) des gespeicherten Stroms zum Zeitpunkt oder null - der
        // Batterieanteil wird dann damit bewertet statt mit 0 EUR.
        usort($wb, function ($a, $b) { return $a[0] <=> $b[0]; });
        $step = 300;
        $sessions = [];
        $cur = null;
        foreach ($wb as [$ms, $w]) {
            $ts = intdiv((int) $ms, 1000);
            $w = (float) $w;
            if ($w <= 100) {
                continue;
            }
            if ($cur !== null && $ts - $cur['lastTs'] > 1800) {
                $sessions[] = $cur;
                $cur = null;
            }
            if ($cur === null) {
                $cur = ['start' => $ts, 'lastTs' => $ts, 'kwh' => 0.0, 'gridKwh' => 0.0, 'ownKwh' => 0.0,
                    'costCt' => 0.0, 'pricedKwh' => 0.0, 'batteryUsed' => false, 'gridMissing' => false, 'priceGap' => false,
                    'batKwh' => 0.0, 'pvKwh' => 0.0, 'batCostCt' => 0.0, 'batUnpriced' => false];
            }
            $kwh = $w * $step / 3600000;
            $bfrac = 0.0;
            if (!array_key_exists($ts, $grid)) {
                $frac = 1.0;
                $cur['gridMissing'] = true;
            } else {
                $g = (float) $grid[$ts];
                $import = max(0.0, -$g);
                $load = (float) ($pv[$ts] ?? 0.0) - $g + (float) ($bat[$ts] ?? 0.0);
                $frac = $load > 0 ? min(1.0, $import / $load) : ($import > 0 ? 1.0 : 0.0);
                // Batterieanteil ebenso anteilig: Entladeleistung / Verbrauch
                $bfrac = $load > 0 ? min(1.0 - $frac, max(0.0, (float) ($bat[$ts] ?? 0.0)) / $load) : 0.0;
            }
            if ((float) ($bat[$ts] ?? 0.0) > 100) {
                $cur['batteryUsed'] = true;
            }
            $gk = $kwh * $frac;
            $bk = $kwh * $bfrac;
            $cur['kwh'] += $kwh;
            $cur['gridKwh'] += $gk;
            $cur['ownKwh'] += $kwh - $gk;
            $cur['batKwh'] += $bk;
            $cur['pvKwh'] += $kwh - $gk - $bk;
            if ($bk > 0) {
                $e = $batCostAt !== null ? $batCostAt($ts) : null;
                if ($e === null) {
                    $cur['batUnpriced'] = true;
                } else {
                    $cur['batCostCt'] += $bk * (float) $e;
                }
            }
            if ($gk > 0) {
                $p = $priceAt($ts);
                if ($p === null) {
                    $cur['priceGap'] = true;
                } else {
                    $cur['costCt'] += $gk * (float) $p[0];
                    $cur['pricedKwh'] += $gk;
                }
            }
            $cur['lastTs'] = $ts;
        }
        if ($cur !== null) {
            $sessions[] = $cur;
        }
        $out = [];
        foreach (array_reverse($sessions) as $s) {
            if ($s['kwh'] < 0.2) {
                continue;
            }
            $end = $s['lastTs'] + $step;
            $noGrid = $s['gridKwh'] < 0.005;
            $out[] = [
                'start'       => $s['start'],
                'end'         => $end,
                'ongoing'     => ($now - $end) < 600,
                'kwh'         => round($s['kwh'], 2),
                'gridKwh'     => round($s['gridKwh'], 2),
                'ownKwh'      => round($s['ownKwh'], 2),
                'costEur'     => ($s['pricedKwh'] > 0 || $noGrid) ? round($s['costCt'] / 100, 2) : null,
                'avgCt'       => $s['pricedKwh'] > 0.005 ? round($s['costCt'] / $s['pricedKwh'], 1) : null,
                // Entgangene Verguetung nur fuer den direkten PV-Anteil - ein
                // bewerteter Batterieanteil steckt schon im Einstandspreis.
                'lostEur'     => $feedInCt > 0 ? round(($s['pvKwh'] + ($s['batUnpriced'] ? $s['batKwh'] : 0.0)) * $feedInCt / 100, 2) : null,
                'batteryKwh'  => round($s['batKwh'], 2),
                'batteryCostEur' => ($s['batKwh'] > 0.005 && !$s['batUnpriced']) ? round($s['batCostCt'] / 100, 2) : null,
                'batteryUnpriced' => $s['batKwh'] > 0.005 && $s['batUnpriced'],
                'batteryUsed' => $s['batteryUsed'],
                'gridMissing' => $s['gridMissing'],
                'priceGap'    => $s['priceGap'],
            ];
            if (count($out) >= 10) {
                break;
            }
        }
        return $out;
    }

    private function BuildHighlights(array $d, array $powerSeries, array $energy, bool $isToday, int $dayStart, int $dayEnd): array
    {
        $out = [];
        $fn = (string) ($d['function'] ?? '');
        $dayWord = $isToday ? NRGDASH_Text::t('today') : NRGDASH_Text::t('on this day');
        // Strompreis-Kurve fuer den Tag: bevorzugt TibberGridReward (echte
        // stuendliche Preise), sonst automatisch der BDEW-Haushalts-
        // durchschnitt als grober Ersatzwert (PriceSlotsForDay(), Dietmar
        // 28.08.2026 - "das sollte auch das ausgelieferte Modul ganz ohne
        // Dich koennen"). [] nur, wenn WIRKLICH keine Quelle verfuegbar ist
        // (auch kein je erfolgreich abgerufener BDEW-Wert) - dann bleiben
        // alle Kosten-Kennzahlen einfach weg statt eine falsche Zahl zu
        // zeigen.
        $priceSlots = $this->PriceSlotsForDay($dayStart, $dayEnd);
        $priceApprox = count($priceSlots) > 0 && !empty($priceSlots[0]['approx']);
        $priceOwn = count($priceSlots) > 0 && !empty($priceSlots[0]['own']);
        $priceEms = count($priceSlots) > 0 && !empty($priceSlots[0]['ems']);
        $emsSrc = $priceEms ? (string) ($priceSlots[0]['src'] ?? '') : '';
        $emsNames = ['fest' => NRGDASH_Text::t('EMS fixed price'), 'fest-angenommen' => NRGDASH_Text::t('EMS fixed price (assumed)'), 'tibber' => NRGDASH_Text::t('Tibber via EMS'), 'tibber-archiv' => NRGDASH_Text::t('Tibber archive via EMS'), 'variable' => NRGDASH_Text::t('EMS price variable')];
        $emsName = $emsNames[$emsSrc] ?? 'EMS';
        $priceSuffix = $priceApprox ? ' ' . NRGDASH_Text::t('(avg. household, BDEW)') : ($priceOwn ? ' ' . NRGDASH_Text::t('(own tariff)') : ($priceEms ? ' (' . $emsName . ')' : ''));
        if (count($priceSlots) > 0) {
            $nowPrice = $this->PriceAt($priceSlots, time());
            if ($nowPrice !== null && in_array($fn, ['grid', 'battery', 'wallbox', 'heatpump'], true)) {
                $label = $priceApprox ? NRGDASH_Text::t('Electricity price') : NRGDASH_Text::t('Electricity price right now');
                $hint = $priceApprox ? NRGDASH_Text::t('Nationwide BDEW household average, retrieved %s days ago - not your tariff; you can enter your own price in the form under "Own import price".', $priceSlots[0]['ageDays'])
                    : ($priceOwn ? NRGDASH_Text::t('Own import price from the form (gross), takes precedence over EMS, Tibber and BDEW.')
                        : ($priceEms ? ($emsSrc === 'fest-angenommen'
                            ? NRGDASH_Text::t('Import price from the EMS (gross, per quarter-hour): %s - assumed because no price history is stored; enter it in the EMS section “Installation”.', $emsName)
                            : NRGDASH_Text::t('Import price from the EMS (gross, per quarter-hour): %s.', $emsName)) : null));
                $item = ['label' => $label . $priceSuffix, 'value' => self::numFmt($nowPrice, 1) . ' ct/kWh'];
                if ($hint !== null) {
                    $item['hint'] = $hint;
                }
                $out[] = $item;
            }
        }

        // --- 1) Generisch aus der Leistungsreihe -----------------------
        if (count($powerSeries) >= 2) {
            $peak = 0.0;
            $activeSlots = 0;
            foreach ($powerSeries as [$ts, $w]) {
                $peak = max($peak, abs((float) $w));
                if (abs((float) $w) > 20) {
                    $activeSlots++;
                }
            }
            $intervalHours = ((float) ($powerSeries[1][0] - $powerSeries[0][0])) / 3600000;
            if ($intervalHours > 0) {
                $out[] = ['label' => NRGDASH_Text::t('Peak power %s', $dayWord), 'value' => $this->FmtWWithUnit($peak)];
                $out[] = ['label' => NRGDASH_Text::t('Operating time %s', $dayWord), 'value' => $this->FmtHours($activeSlots * $intervalHours)];
            }
        }
        // Energie des ausgewaehlten Tages aus den bereits berechneten
        // 14-Tage-Balken herauspicken (kein zweiter Archiv-Zugriff noetig).
        $dayKey = date('Y-m-d', $dayStart);
        foreach (($energy['bars'] ?? []) as [$bd, $bv]) {
            if ($bd === $dayKey) {
                $unit = $energy['unit'] ?: 'kWh';
                $approxMark = !empty($energy['approx']) ? '≈ ' : '';
                $out[] = ['label' => NRGDASH_Text::t('Energy %s', $dayWord), 'value' => $approxMark . self::numFmt((float) $bv, 1) . ' ' . $unit];
                break;
            }
        }

        // --- 2) Funktionsspezifisch -------------------------------------
        if ($fn === 'battery') {
            $capId = (int) ($d['batteryCapacityID'] ?? 0);
            $socId = (int) ($d['socID'] ?? 0);
            $capacityKWh = ($capId > 0) ? $this->resolveVariableValue($capId) : null;
            $socPercent = ($socId > 0) ? $this->resolveVariableValue($socId) : null;
            $houseLoadW = $this->EstimateHouseLoadW();
            if ($capacityKWh !== null && $socPercent !== null && $houseLoadW !== null) {
                $usableKWh = $capacityKWh * max(0, min(100, $socPercent)) / 100;
                // Sehr geringe/negative Hauslast (z.B. gerade PV-Ueberschuss)
                // wuerde eine absurd hohe/negative Laufzeit ergeben - unterhalb
                // 50 W gilt "reicht praktisch beliebig lange" statt einer
                // konkreten (falschen) Praezisionszahl.
                if ($houseLoadW < 50) {
                    $out[] = ['label' => NRGDASH_Text::t('Lasts during a power outage'), 'value' => NRGDASH_Text::t('> 24 h'), 'hint' => NRGDASH_Text::t('At currently very low house load')];
                } else {
                    $hours = $usableKWh / ($houseLoadW / 1000);
                    $out[] = [
                        'label' => NRGDASH_Text::t('Lasts during a power outage'),
                        'value' => $this->FmtHours($hours),
                        'hint' => NRGDASH_Text::t('Estimate at the current house load of %s - in real island operation the battery usually supplies only the emergency circuits, not the whole house.', $this->FmtWWithUnit($houseLoadW)),
                    ];
                }
            }
        } elseif ($fn === 'grid') {
            $energyImportID = (int) ($d['energyImportID'] ?? 0);
            $energyExportID = (int) ($d['energyExportID'] ?? 0);
            $importKWh = ($energyImportID > 0) ? $this->PeriodEnergyCounter($energyImportID, $dayStart, $dayEnd) : null;
            $exportKWh = ($energyExportID > 0) ? $this->PeriodEnergyCounter($energyExportID, $dayStart, $dayEnd) : null;
            // Rueckfall auf Leistungsintegration NUR ohne echten Zaehler
            // (z.B. reine InverterHub-Quelle ohne eigene *EnergyID) - ein
            // MeterHub-Netzzaehler hat energyImportID/energyExportID immer,
            // dessen Zaehlerstand ist reset-sicher und unabhaengig von der
            // Archiv-Aufloesung der Leistungsreihe.
            if (($importKWh === null || $exportKWh === null) && count($powerSeries) >= 2) {
                $intervalHours = ((float) ($powerSeries[1][0] - $powerSeries[0][0])) / 3600000;
                $impFallback = 0.0; $expFallback = 0.0;
                foreach ($powerSeries as [$ts, $w]) {
                    if ($w < 0) {
                        $impFallback += abs($w) * $intervalHours / 1000;
                    } else {
                        $expFallback += $w * $intervalHours / 1000;
                    }
                }
                if ($importKWh === null) { $importKWh = $impFallback; }
                if ($exportKWh === null) { $exportKWh = $expFallback; }
            }
            if ($importKWh !== null) {
                $out[] = ['label' => NRGDASH_Text::t('Grid import %s', $dayWord), 'value' => self::numFmt($importKWh, 1) . ' kWh'];
            }
            if ($exportKWh !== null) {
                $out[] = ['label' => NRGDASH_Text::t('Feed-in %s', $dayWord), 'value' => self::numFmt($exportKWh, 1) . ' kWh'];
            }
            // Einspeise-Erloes (Horst, 17.10.2026: "kann man sehen was man bisher durch
            // Einspeisung erwirtschaftet hat? taeglich und monatlich") - eingespeiste kWh
            // mal Einspeiseverguetung (EMS oder Formularfeld, siehe FeedInTariffCt()).
            // Ohne Verguetung keine Zeile: kein Tarif wird stillschweigend angenommen.
            $feedCt = $this->FeedInTariffCt();
            if ($feedCt > 0) {
                $feedHint = function (float $kwh) use ($feedCt): string {
                    return NRGDASH_Text::t('%s kWh fed in at %s ct/kWh (currently entered tariff - not adjusted retroactively if it has changed; negative spot-price quarter-hours under § 51 EEG are not deducted).', self::numFmt($kwh, 1), self::numFmt($feedCt, 2));
                };
                if ($exportKWh !== null) {
                    $out[] = ['label' => NRGDASH_Text::t('Feed-in revenue %s', $dayWord), 'value' => self::numFmt($exportKWh * $feedCt / 100, 2) . ' €', 'hint' => $feedHint($exportKWh)];
                }
                // Monat nur mit echtem Zaehler (Differenz zweier Zaehlerstaende, guenstig); ohne Zaehler
                // waere eine Monatssumme ein schwerer Archivlauf ueber die Leistungsreihe.
                if ($energyExportID > 0) {
                    $monthNames = [NRGDASH_Text::t('January'), NRGDASH_Text::t('February'), NRGDASH_Text::t('March'), NRGDASH_Text::t('April'), NRGDASH_Text::t('May'), NRGDASH_Text::t('June'), NRGDASH_Text::t('July'), NRGDASH_Text::t('August'), NRGDASH_Text::t('September'), NRGDASH_Text::t('October'), NRGDASH_Text::t('November'), NRGDASH_Text::t('December')];
                    $monthStart = strtotime(date('Y-m-01 00:00:00', $dayStart));
                    $monthEnd = min(strtotime('+1 month', $monthStart), time());
                    $monthKWh = $this->PeriodEnergyCounter($energyExportID, $monthStart, $monthEnd);
                    if ($monthKWh !== null) {
                        $isThisMonth = date('Y-m', $dayStart) === date('Y-m');
                        $monthLabel = $isThisMonth ? NRGDASH_Text::t('this month') : NRGDASH_Text::t('in %s %s', $monthNames[(int) date('n', $dayStart) - 1], date('Y', $dayStart));
                        $out[] = ['label' => NRGDASH_Text::t('Feed-in revenue %s', $monthLabel), 'value' => self::numFmt($monthKWh * $feedCt / 100, 2) . ' €', 'hint' => $feedHint($monthKWh)];
                    }
                    // Jahressicht und Abschlag-Abgleich (Dietmar, 17.10.2026: "Jahresverguetung, daraus eine
                    // monatliche Abschlagsrechnung, und gegen den Abschlagsbetrag rechnen - was muss man
                    // zurueckzahlen oder bekommt man mehr ausbezahlt"). Alles nur mit lueckenlosem Archiv:
                    // PeriodEnergyCounterStrict() liefert null, wenn der Zaehler im Zeitraum nicht von Anfang an
                    // archiviert ist, statt still eine Teilsumme zu zeigen.
                    $yearStart = strtotime(date('Y-01-01 00:00:00', $dayStart));
                    $yearKWh = $this->PeriodEnergyCounterStrict($energyExportID, $yearStart, min(strtotime('+1 year', $yearStart), time()));
                    if ($yearKWh !== null) {
                        $yearLabel = date('Y', $dayStart) === date('Y') ? NRGDASH_Text::t('this year') : date('Y', $dayStart);
                        $out[] = ['label' => NRGDASH_Text::t('Feed-in revenue %s', $yearLabel), 'value' => self::numFmt($yearKWh * $feedCt / 100, 2) . ' €', 'hint' => $feedHint($yearKWh)];
                    }
                    if ($isToday) {
                        $nowTs = time();
                        $r12KWh = $this->PeriodEnergyCounterStrict($energyExportID, strtotime('-1 year', $nowTs), $nowTs);
                        $r12Eur = $r12KWh !== null ? $r12KWh * $feedCt / 100 : null;
                        if ($r12Eur !== null) {
                            $out[] = ['label' => NRGDASH_Text::t('Feed-in revenue last 12 months'), 'value' => self::numFmt($r12Eur, 2) . ' €', 'hint' => $feedHint($r12KWh)];
                            $out[] = ['label' => NRGDASH_Text::t('Recommended advance payment'), 'value' => NRGDASH_Text::t('%s €/month', self::numFmt($r12Eur / 12, 2)), 'hint' => NRGDASH_Text::t('One twelfth of the revenue of the last 12 months - this is how high the monthly advance payment would have to be for the annual settlement to balance out (the seasons are already included).')];
                        }
                        $abschlag = $this->readFloatProperty('FeedInAbschlagEUR', 0.0);
                        $fmtDiff = function (float $v): string {
                            $a = self::numFmt(abs($v), 2) . ' €';
                            return $v >= 0 ? NRGDASH_Text::t('+%s paid out more', $a) : NRGDASH_Text::t('−%s to be refunded', $a);
                        };
                        if ($abschlag > 0) {
                            $doneMonths = (int) date('n', $nowTs) - 1;
                            if ($doneMonths >= 1) {
                                $curYearStart = strtotime(date('Y-01-01 00:00:00', $nowTs));
                                $doneKWh = $this->PeriodEnergyCounterStrict($energyExportID, $curYearStart, strtotime(date('Y-m-01 00:00:00', $nowTs)));
                                if ($doneKWh !== null) {
                                    $earned = $doneKWh * $feedCt / 100;
                                    $paid = $abschlag * $doneMonths;
                                    $out[] = ['label' => NRGDASH_Text::t('Advance payment reconciliation to the end of %s', $monthNames[$doneMonths - 1]), 'value' => $fmtDiff($earned - $paid), 'hint' => NRGDASH_Text::t('Revenue %s € versus %s advance payments of %s € each = %s € (completed months of this year).', self::numFmt($earned, 2), $doneMonths, self::numFmt($abschlag, 2), self::numFmt($paid, 2))];
                                }
                            }
                            if ($r12Eur !== null) {
                                $out[] = ['label' => NRGDASH_Text::t('Annual settlement (projection)'), 'value' => $fmtDiff($r12Eur - 12 * $abschlag), 'hint' => NRGDASH_Text::t('Revenue of the last 12 months (%s €) versus 12 advance payments of %s € each (%s €). An estimate - the actual settlement depends on the course until the end of the year.', self::numFmt($r12Eur, 2), self::numFmt($abschlag, 2), self::numFmt(12 * $abschlag, 2))];
                            }
                        }
                    }
                }
            }
            // Weitere Netzzaehler, die collapseToSingleGrid() an diesen
            // Knoten gehaengt hat (11.09.2026) - der Abrechnungszaehler bleibt
            // so sichtbar, ohne den Live-Fluss zu treiben.
            foreach ((array) ($d['secondaryGrid'] ?? []) as $sg) {
                $tags = [];
                if (($sg['authority'] ?? '') === 'billing') { $tags[] = NRGDASH_Text::t('billing'); }
                if (($sg['latency'] ?? '') === 'delayed') { $tags[] = NRGDASH_Text::t('delayed'); }
                $out[] = [
                    'label' => NRGDASH_Text::t('Additional grid meter'),
                    'value' => (string) ($sg['label'] ?? '?') . ($tags ? ' (' . implode(', ', $tags) . ')' : ''),
                    'hint'  => NRGDASH_Text::t('Not used for live flow, balance or price - the energy flow has exactly one grid node.'),
                ];
            }
            // Bezugskosten mit dem je Zeitpunkt tatsaechlich gueltigen
            // Tibber-Preis gewichtet (nicht dem aktuellen) - Preise
            // schwanken stuendlich, ein Tagesdurchschnitt waere ungenau.
            $importCost = $this->DayCostEUR($powerSeries, $priceSlots, -1);
            if ($importCost !== null) {
                $out[] = ['label' => NRGDASH_Text::t('Grid import cost %s', $dayWord) . $priceSuffix, 'value' => self::numFmt($importCost, 2) . ' €'];
            }
            // "Ersparnis durch dynamischen Tarif/zeitvariable Netzentgelte"
            // (Dietmar, 28.08.2026) - NICHT die PV/Batterie-Ersparnis (die
            // steht separat beim Solar-Knoten), sondern: fuer EXAKT dieselbe
            // bezogene Menge Netzstrom, was kostet sie mit dem echten
            // Tibber-Tarif (inkl. zeitvariabler §14a-Netzentgelte, siehe
            // TIBBERGR_GetPriceCurve()-Vertrag) gegenueber einem deutschen
            // Standardtarif (BDEW-Haushaltsdurchschnitt, FLACH über den
            // ganzen Tag)? Nur sinnvoll/anzeigbar, wenn Tibber TATSAECHLICH
            // aktiv ist (sonst waere "echter Tarif" = "Standardtarif" und
            // die Differenz truegerisch 0) UND ein BDEW-Vergleichswert
            // vorliegt.
            if (!$priceApprox && $importCost !== null) {
                $bdewRef = $this->CurrentBdewPrice();
                if ($bdewRef !== null) {
                    $standardCost = $importKWh * $bdewRef['priceCtPerKWh'] / 100;
                    $tariffSaving = $standardCost - $importCost;
                    $out[] = [
                        'label' => NRGDASH_Text::t('Savings from dynamic tariff %s', $dayWord),
                        'value' => self::numFmt($tariffSaving, 2) . ' €',
                        'hint' => NRGDASH_Text::t('The same grid import quantity (%s kWh) at the dynamic Tibber tariff including time-variable grid fees instead of the German standard tariff (BDEW household average, %s ct/kWh).', self::numFmt($importKWh, 1), self::numFmt($bdewRef['priceCtPerKWh'], 1)),
                    ];
                }
            }
            // Grid-Reward-Erloes (bezahlte Flexibilitaet, z.B. Batterie/
            // Fahrzeug wird von Tibber ferngesteuert entladen/geladen) -
            // eine echte Einnahme, kein Kostenvorteil, deshalb als eigene
            // Zeile statt in die Ersparnis eingerechnet.
            $rewardEUR = $this->GridRewardEarningsTodayEUR();
            if ($rewardEUR !== null) {
                $out[] = [
                    'label' => NRGDASH_Text::t('Grid reward revenue %s', $dayWord),
                    'value' => self::numFmt($rewardEUR, 2) . ' €',
                    'hint' => NRGDASH_Text::t('Compensation from Tibber Grid Rewards for remotely controlled flexibility (e.g. battery/vehicle discharging).'),
                ];
            }
        }
        if ($fn === 'pv') {
            // "Was hat die Anlage heute gespart" (Dietmar, 28.08.2026) -
            // bewusst nur der Direktverbrauchs-Anteil (PV-Erzeugung minus
            // Einspeisung) mal Strompreis, NICHT zusaetzlich Batterie-
            // Entladung: die Batterie laedt selbst ueberwiegend aus PV-
            // Ueberschuss, eine separate Batterie-Ersparnis wuerde denselben
            // Solarstrom ein zweites Mal gutschreiben (Doppelzaehlung).
            $dayKey = date('Y-m-d', $dayStart);
            $pvKWhToday = null;
            foreach (($energy['bars'] ?? []) as [$bd, $bv]) {
                if ($bd === $dayKey) {
                    $pvKWhToday = (float) $bv;
                    break;
                }
            }
            $grid = $this->GridDayEnergyKWh($dayStart, $dayEnd);
            if ($pvKWhToday !== null && $grid !== null && count($priceSlots) > 0) {
                $selfUsedKWh = max(0, $pvKWhToday - $grid['exportKWh']);
                // Durchschnittspreis des Tages aus den Slots (fuer eine
                // einzelne Tages-Summe reicht das - im Gegensatz zur
                // zeitpunktgenauen Kostenberechnung oben, wo es auf die
                // Stunde ankommt).
                $avgPrice = array_sum(array_column($priceSlots, 'price')) / count($priceSlots);
                $out[] = [
                    'label' => NRGDASH_Text::t('Savings %s', $dayWord) . $priceSuffix,
                    'value' => self::numFmt($selfUsedKWh * $avgPrice / 100, 2) . ' €',
                    'hint' => $priceApprox
                        ? NRGDASH_Text::t('Solar power consumed directly (%s kWh) at the BDEW household average - without additional battery savings (otherwise the same solar power would be credited twice).', self::numFmt($selfUsedKWh, 1))
                        : NRGDASH_Text::t('Solar power consumed directly (%s kWh) at the daily average of the electricity prices - without additional battery savings (otherwise the same solar power would be credited twice).', self::numFmt($selfUsedKWh, 1)),
                ];
            }
        }
        if ($fn === 'wallbox' || $fn === 'heatpump') {
            $cost = $this->DayCostEUR($powerSeries, $priceSlots, 1);
            if ($cost !== null) {
                $hint = $priceApprox
                    ? NRGDASH_Text::t('Approximation with the nationwide BDEW household average instead of a real hourly price.')
                    : NRGDASH_Text::t('Based on the electricity price valid at the time.');
                $out[] = ['label' => NRGDASH_Text::t('Cost %s', $dayWord) . $priceSuffix, 'value' => self::numFmt($cost, 2) . ' €', 'hint' => $hint];
            }
        }
        if ($fn === 'wallbox' && !empty($d['vehicleRangeKm'])) {
            $out[] = [
                'label' => NRGDASH_Text::t('Estimated range'),
                'value' => round((float) $d['vehicleRangeKm']) . ' km',
                'hint' => NRGDASH_Text::t('At the vehicle\'s current state of charge'),
            ];
        }

        return $out;
    }

    /** Netzbezug/-einspeisung des Tages in kWh (fuer die PV-"Ersparnis"-
     *  Kennzahl) - findet das Netz-Geraet selbst und fragt dessen eigene
     *  Leistungsreihe ab, damit die PV-Detailseite nicht auf Werte
     *  angewiesen ist, die nur beim Aufruf der Netz-Detailseite berechnet
     *  werden. null, wenn kein Netz-Geraet aufgeloest werden kann. */
    private function GridDayEnergyKWh(int $dayStart, int $dayEnd): ?array
    {
        $all = $this->GetDevices();
        $gi = $this->primaryGridDevice($all);
        // Nur der primaere Netzknoten (11.09.2026) - nicht "der erste grid-
        // Eintrag", siehe primaryGridDevice().
        foreach ($gi === null ? [] : [$all[$gi]] as $dev) {
            $this->resolvePowerValue($dev);
            $powerID = (int) (!empty($dev['usingFallback']) ? ($dev['fallbackPowerID'] ?? 0) : ($dev['powerID'] ?? 0));
            $series = $this->DaySeries($powerID, $dayStart, $dayEnd);
            if (count($series) < 2) {
                return null;
            }
            if ($this->activePowerSign($dev) === -1) {
                $series = array_map(function ($p) { return [$p[0], -$p[1]]; }, $series);
            }
            $intervalHours = ((float) ($series[1][0] - $series[0][0])) / 3600000;
            $importKWh = 0.0;
            $exportKWh = 0.0;
            foreach ($series as [$ts, $w]) {
                if ($w < 0) {
                    $importKWh += abs($w) * $intervalHours / 1000;
                } else {
                    $exportKWh += $w * $intervalHours / 1000;
                }
            }
            return ['importKWh' => $importKWh, 'exportKWh' => $exportKWh];
        }
        return null;
    }

    /** Aktuelle Netto-Hauslast in Watt, dieselbe Formel wie module.html
     *  (houseW = pv - grid + bat, "+" bei grid/bat = Einspeisung/Entladen) -
     *  null, wenn keins der beteiligten Geraete aufgeloest werden kann. */
    private function EstimateHouseLoadW(): ?float
    {
        $devices = $this->GetDevices();
        // Netz nur vom primaeren Netzknoten (11.09.2026): vorher gewann hier
        // der LETZTE grid-Eintrag, waehrend Preis/Bilanz den ERSTEN nahmen -
        // zwei Antworten im selben Bild, siehe primaryGridDevice().
        $gi = $this->primaryGridDevice($devices);
        // SUMME aller pv-/battery-Knoten statt nur des ERSTEN gefundenen
        // (Fund 14.09.2026, Solarpark: 24 einzelne unverschachtelte WR ohne
        // 'house'-Knoten - der letzte gefundene pv-Wert war nur ein
        // einzelner WR (~7 kW), die Bilanz zog davon die GESAMTE
        // Park-Einspeisung ab und ergab mehrere Megawatt Schein-Bezug).
        $pvSum = 0.0; $hasPv = false; $grid = null; $batSum = 0.0; $house = null;
        foreach ($devices as $i => $dev) {
            $val = $this->resolvePowerValue($dev);
            if ($val === null) {
                continue;
            }
            switch ($dev['function'] ?? '') {
                case 'house':    $house = $val; break;
                case 'pv':       $pvSum += $val; $hasPv = true; break;
                case 'grid':     if ($i === $gi) { $grid = $val; } break;
                case 'battery':  $batSum += $val; break;
            }
        }
        if ($house !== null) {
            return $house;
        }
        if ($hasPv && $grid !== null) {
            return $pvSum - $grid + $batSum;
        }
        return null;
    }

    private function FmtWWithUnit(float $w): string
    {
        $a = abs($w);
        return $a >= 10000
            ? self::numFmt($w / 1000, 1) . ' kW'
            : self::numFmt($w, 0) . ' W';
    }

    /** Zahl mit sprachabhängigem Dezimal-/Tausendertrenner (Deutsch ,. / Englisch .,). */
    private static function numFmt(float $v, int $dec): string
    {
        // Muster '1,234.5' (Englisch) bzw. '1.234,5' (Deutsch): Tausender- und Dezimaltrenner stehen in der Übersetzung
        preg_match('/1(\D*)234(\D*)5/', NRGDASH_Text::t('Number format 1,234.5'), $m);
        return number_format($v, $dec, $m[2] ?? '.', $m[1] ?? ',');
    }

    private function FmtHours(float $hours): string
    {
        if ($hours >= 24) {
            return NRGDASH_Text::t('> 24 h');
        }
        $h = floor($hours);
        $m = round(($hours - $h) * 60);
        if ($m === 60.0) {
            $h++; $m = 0;
        }
        return $h > 0 ? NRGDASH_Text::t('%s h %s min', $h, $m) : NRGDASH_Text::t('%s min', $m);
    }

    /**
     * Loest generisch alle `ID`-/`IDs`-Vertragsfelder eines Geraets in
     * Anzeigezeilen auf: Variablenname (vergibt der Anbieter, deshalb
     * type-neutral verwendbar), formatierter Wert (Profil des Anbieters)
     * und Aktualitaets-Zeitstempel. Die L1-L3-Gruppierung passiert im
     * Frontend rein anhand des Namens.
     */
    private function DetailValues(array $d): array
    {
        $rows = [];
        $add = function ($vid, string $field) use (&$rows) {
            $vid = (int) $vid;
            if ($vid <= 0 || !IPS_VariableExists($vid)) {
                return;
            }
            $v = IPS_GetVariable($vid);
            $rows[] = [
                'field' => $field,
                'name'  => IPS_GetName($vid),
                'value' => GetValueFormatted($vid),
                'ts'    => (int) $v['VariableUpdated'],
            ];
        };
        // Felder, die ChargerControlInfo() bereits prominent im Steuer-Panel
        // zeigt (Freigabe/Limit/Ablehnungsgrund) - hier ausschliessen, sonst
        // stehen dieselben Werte doppelt und ohne den erklaerenden Kontext
        // des Steuer-Panels da (Dietmar 31.08.2026: "Beschriftung und
        // Aussage gehoeren zusammen", genau das ist die Aufgabe des
        // Steuer-Panels, nicht dieser generischen Tabelle).
        $controlFields = ['chargeEnableID', 'currentLimitID', 'blockReasonID', 'pluggedInAtID', 'pluggedOutAtID', 'chargeTimeSecID', 'connectionTimeSecID'];
        foreach ($d as $field => $val) {
            if ($field === 'instanceID' || str_starts_with($field, '_') || in_array($field, $controlFields, true)) {
                continue;
            }
            if (preg_match('/IDs$/', $field) && is_array($val)) {
                foreach ($val as $vid) {
                    $add($vid, $field);
                }
            } elseif (preg_match('/ID$/', $field) && is_numeric($val)) {
                $add($val, $field);
            }
        }
        return $rows;
    }

    /** Erste Archiv-Instanz (Standard-Setup: genau eine). */
    private function ArchiveID(): int
    {
        $ids = IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}');
        return count($ids) > 0 ? (int) $ids[0] : 0;
    }

    // 1:1 NRGDashboardPVMonitor::ArchiveValueAt()/PeriodEnergyCounter() -
    // Fund MeterHub-Sitzung, 18.09.2026 (Solarpark Hofweier, NAP-Instanz
    // #52250): die "Einspeisung/Netzbezug an diesem Tag"-Kennzahl in
    // BuildHighlights() integrierte bisher NUR die 5-Minuten-Leistungsreihe
    // (Riemann-Summe ueber powerSeries) - bei Luecken/unregelmaessiger
    // Archiv-Aufloesung (hier: 787,8 statt echter 4.531,2 kWh laut MeterHubs
    // eigenem Archiv-Zaehlerabgleich, Faktor ~5,75) weicht das erheblich vom
    // echten Zaehlerstand ab. Jetzt bevorzugt PeriodEnergyCounter() den
    // ECHTEN kumulativen Energiezaehler (energyImportID/energyExportID,
    // reset-sicher per Start-/End-Zaehlerstand), Leistungsintegration bleibt
    // nur der Rueckfall ohne Zaehlerfeld (z.B. reine InverterHub-PV/Batterie
    // ohne eigene *EnergyID).
    private function ArchiveValueAt(int $aid, int $vid, int $t): ?float
    {
        if ($t <= 0) {
            return null;
        }
        $r = @AC_GetLoggedValues($aid, $vid, 0, $t, 1);
        return (is_array($r) && count($r) > 0) ? (float) $r[0]['Value'] : null;
    }

    /** Wie PeriodEnergyCounter(), aber OHNE Rueckfall: ist der Zaehler zu Beginn des Zeitraums nicht
     *  archiviert (kein Wert bis $start), gibt es null statt einer stillen Teilsumme. Fuer Jahres- und
     *  12-Monats-Summen, bei denen eine zu kurze Archivierung sonst eine zu kleine Zahl zeigen wuerde. */
    private function PeriodEnergyCounterStrict(int $vid, int $start, int $end): ?float
    {
        if ($vid <= 0 || !IPS_VariableExists($vid)) {
            return null;
        }
        $aid = $this->ArchiveID();
        if ($aid <= 0 || !@AC_GetLoggingStatus($aid, $vid)) {
            return null;
        }
        $startVal = $this->ArchiveValueAt($aid, $vid, $start);
        $endVal = ($end >= time() - 5) ? (float) GetValue($vid) : $this->ArchiveValueAt($aid, $vid, $end);
        if ($startVal === null || $endVal === null) {
            return null;
        }
        $delta = $endVal - $startVal;
        return ($delta >= 0) ? $delta : null;
    }

    private function PeriodEnergyCounter(int $vid, int $start, int $end): ?float
    {
        if ($vid <= 0 || !IPS_VariableExists($vid)) {
            return null;
        }
        $aid = $this->ArchiveID();
        if ($aid <= 0 || !@AC_GetLoggingStatus($aid, $vid)) {
            return null;
        }
        $endVal = ($end >= time() - 5) ? (float) GetValue($vid) : $this->ArchiveValueAt($aid, $vid, $end);
        if ($endVal === null) {
            return null;
        }
        $startVal = $this->ArchiveValueAt($aid, $vid, $start);
        if ($startVal === null) {
            // Archivluecke um den Tagesbeginn (Fund MeterHub-Sitzung,
            // 18.09.2026, Solarpark Albersboesch: keine archivierte Zeile
            // zwischen gestern Abend und heute 07:03 Uhr, nicht mal
            // Mitternacht) - die alte Suche ab Unix-Epoche 0 konnte dabei
            // einen viel AELTEREN, voelligen unpassenden Archivpunkt als
            // "Referenz" erwischen und einen Fantasiewert erzeugen (53,3
            // statt echter ~0,011 Mio. kWh). Jetzt NUR innerhalb des
            // angefragten Tages gesucht (chronologisch erster Punkt
            // zwischen $start und $end, explizit sortiert statt sich auf
            // die Rueckgabereihenfolge von AC_GetLoggedValues() zu
            // verlassen) - fehlt auch das, bleibt der Tag ehrlich ohne
            // Wert statt zu raten.
            $r = @AC_GetLoggedValues($aid, $vid, $start, $end, 0);
            if (is_array($r) && count($r) > 0) {
                usort($r, function ($a, $b) { return $a['TimeStamp'] <=> $b['TimeStamp']; });
                $startVal = (float) $r[0]['Value'];
            } else {
                $startVal = null;
            }
        }
        if ($startVal === null) {
            return null;
        }
        $delta = $endVal - $startVal;
        return ($delta >= 0) ? $delta : null;
    }

    /**
     * Wird die Variable bereits archiviert? Nur lesend: die Visualisierung schaltet die Archivierung fremder Variablen nie selbst ein
     * (Store-Review 30.10.2026: das Logging liegt in der Hoheit des Benutzers). Einschalten geht nur ausdruecklich ueber den Knopf im
     * Formular (EnableArchiving()).
     */
    private function ArchivingActive(int $vid): bool
    {
        $arch = $this->ArchiveID();
        return $arch > 0 && $vid > 0 && IPS_VariableExists($vid) && (bool) AC_GetLoggingStatus($arch, $vid);
    }

    /**
     * Knopf im Formular ("Archivierung der Geräteleistungen aktivieren"): schaltet auf ausdrueckliche Anweisung des Benutzers die Archivierung
     * der Leistungsvariablen aller gefundenen Geraete ein, soweit sie noch nicht archiviert werden. Rueckgabe: Klartext fuer das Meldungsfenster.
     */
    public function EnableArchiving(): string
    {
        $arch = $this->ArchiveID();
        if ($arch <= 0) {
            return NRGDASH_Text::t('There is no archive instance, archiving cannot be switched on.');
        }
        $todo = [];
        foreach ($this->GetDevices() as $d) {
            foreach ([(int) ($d['powerID'] ?? 0), (int) ($d['fallbackPowerID'] ?? 0)] as $vid) {
                if ($vid > 0 && IPS_VariableExists($vid) && !AC_GetLoggingStatus($arch, $vid)) {
                    $todo[$vid] = trim((string) ($d['label'] ?? '')) !== '' ? (string) $d['label'] : IPS_GetName($vid);
                }
            }
        }
        if (count($todo) === 0) {
            return NRGDASH_Text::t('All power variables of the found devices are already archived.');
        }
        foreach (array_keys($todo) as $vid) {
            AC_SetLoggingStatus($arch, $vid, true);
        }
        IPS_ApplyChanges($arch);
        $this->LogMessage(NRGDASH_Text::t('Archiving switched on at the user\'s request for %d power variables', count($todo)), KL_MESSAGE);
        return NRGDASH_Text::t("Archiving was switched on for %d power variable(s):\n- %s\nThe charts will fill up over time from now on.", count($todo), implode("\n- ", array_values($todo)));
    }

    /**
     * 5-Minuten-Verlauf einer Variablen fuer einen Tag ([ms, wert]-Paare,
     * chronologisch). Leer, wenn Variable fehlt oder nicht archiviert wird
     * - die Detailseite zeigt dann einen Hinweis statt eines leeren Charts.
     */
    // Sanity-Obergrenze fuer archivierte Leistungswerte (01.09.2026, Dietmar:
    // "2204,91 kWh von einer 9,18 kWp PV Anlage" - ein einzelner defekter
    // Messwert von 261.554.185 W nachts in InverterHubs eigenem Archiv hat
    // den kompletten Tagesbalken auf einen absurden Wert gezogen). Bewusst
    // KEIN anlagenspezifischer Wert (waere hart verdrahtet, CLAUDE.md
    // Kernprinzip 2) - urspruenglich 1 MW ("implausibel fuer jede Heim-/
    // Kleingewerbe-Anlage"), das war aber SELBST ein anlagenspezifischer
    // Wert, nur unausgesprochen: Solarpark Hofweier (MeterHub-NAP-Instanz)
    // liefert live legitim ueber 1 MW (18.09.2026, Fund MeterHub-Sitzung:
    // Leistungs-Chart einer Solarpark-Instanz zeigte statt der echten Kurve
    // eine Trapezform, weil reihenweise echte >1MW-Werte hier verworfen
    // wurden). 50 MW ist fuer JEDE reale Anlage - vom Wallbox-Hausanschluss
    // bis zum kommerziellen Solarpark - immer noch implausibel, faengt den
    // urspruenglichen Defektwert (261.554.185 W) mit deutlichem Abstand
    // weiterhin ab.
    private const IMPLAUSIBLE_POWER_W = 50_000_000.0;

    /**
     * NACHTRAG 01.09.2026 (Dietmar: "Passt aber immer noch nicht die
     * Anzeige!" - bei PVMonitor/WPMonitor pruefte der erste Fix nur 'Avg',
     * das verduennt einen einzelnen Ausreisser ueber Tag/Monat so stark,
     * dass er unauffaellig unter der Implausibilitaetsgrenze bleibt. Hier
     * bei der 5-Minuten-Reihe ist die Verduennung zwar kleiner, aber
     * 'Max'/'Min' bleiben trotzdem die korrektere, konsistente Pruefstelle
     * (zeigen den Rohwert unverduennt, unabhaengig von der Aggregationsstufe).
     */
    private function RowHasImplausiblePower(array $row): bool
    {
        $max = isset($row['Max']) ? abs((float) $row['Max']) : 0.0;
        $min = isset($row['Min']) ? abs((float) $row['Min']) : 0.0;
        if (max($max, $min) > self::IMPLAUSIBLE_POWER_W) {
            return true;
        }
        // Mittelwert muss zwischen Min und Max liegen (0.17.10): kaputte Aggregate
        // (z. B. Archiv-Typ "Zaehler" oder beschaedigte Zeile) haben Avg weit ueber Max.
        if (isset($row['Avg'], $row['Min'], $row['Max'])) {
            $avg = (float) $row['Avg'];
            $tol = max(1.0, 0.001 * max($max, $min));
            if ($avg > (float) $row['Max'] + $tol || $avg < (float) $row['Min'] - $tol) {
                return true;
            }
        }
        return false;
    }

    private const AGG_HOUR = 0;
    private const AGG_DAY = 1;
    private const AGG_5MIN = 5;

    /**
     * 1:1 NRGDashboardPVMonitor::PowerToEnergy() (Store-Checkliste 9g,
     * 13.09.2026 dort erarbeitet) - hier fuer die Quoten-Kennzahlen
     * (Autarkie/Eigenverbrauch) gebraucht, die anders als die bisherigen
     * Tages-Kennzahlen auch Monat/Jahr/Gesamt abdecken sollen. Bis 2 Tage
     * TAGEWEISE in 5-Minuten-Aufloesung (genau), laengere Zeitraeume
     * MONATSWEISE ueber die Stundenstufe - AC_GetAggregatedValues bricht bei
     * haeufig schreibenden Variablen sonst mit "Zu viele Werte (>50000)" ab.
     */
    private function PowerToEnergy(int $vid, int $start, int $end, int $sign): float
    {
        if ($vid <= 0 || !IPS_VariableExists($vid)) {
            return 0.0;
        }
        $aid = $this->ArchiveID();
        if ($aid <= 0 || !@AC_GetLoggingStatus($aid, $vid)) {
            return 0.0;
        }
        $long = strtotime('+2 day', $start) < $end;
        $level = $long ? self::AGG_HOUR : self::AGG_5MIN;
        $hours = $long ? 1.0 : 5.0 / 60.0;
        $kwh = 0.0;
        $dbgRows = 0; $dbgSkipped = 0; $dbgChunksFalse = 0;
        for ($from = $start; $from < $end; $from = $to) {
            $to = min($end, $long ? strtotime('+1 month', strtotime(date('Y-m-01', $from))) : strtotime('+1 day', strtotime('today', $from)));
            $data = @AC_GetAggregatedValues($aid, $vid, $level, $from, $to, 0);
            if (!is_array($data)) {
                // EIN beschaedigter Datensatz irgendwo im Chunk (Zeitstempel nicht
                // auf die Aggregations-Grenze ausgerichtet, live gefunden 23.09.2026
                // bei Dietmar: "Ungueltige Aggregation hour") laesst
                // AC_GetAggregatedValues() den KOMPLETTEN Chunk als FALSE liefern -
                // vorher fiel dadurch z.B. der gesamte laufende Monat auf 0 kWh
                // (Quoten-Knopf zeigte "keine Daten", obwohl die Rohwerte da waren).
                // Muster wie PVMonitor::DayAggregatesResilient(): bei FALSE
                // tageweise nachfragen, bei erneutem FALSE aus den 5-Minuten-
                // Rohwerten selbst nachrechnen statt den Chunk komplett zu verwerfen.
                $dbgChunksFalse++;
                $kwh += $this->PowerToEnergyResilientChunk($aid, $vid, $from, $to, $sign);
                continue;
            }
            foreach ($data as $row) {
                $dbgRows++;
                if ($this->RowHasImplausiblePower($row)) {
                    $dbgSkipped++;
                    continue;
                }
                $avg = (float) $row['Avg'];
                $part = ($sign > 0) ? max(0.0, $avg) : max(0.0, -$avg);
                $kwh += $part * $hours / 1000.0;
            }
        }
        $this->SendDebug(__FUNCTION__, sprintf(
            'Variable #%d, sign=%d, %s – %s, Stufe %d: %d Zeilen, %d verworfen, %d Chunks ohne Daten (Rückfall), Ergebnis %.3f kWh',
            $vid, $sign, date('Y-m-d H:i', $start), date('Y-m-d H:i', $end), $level, $dbgRows, $dbgSkipped, $dbgChunksFalse, $kwh
        ), 0);
        return $kwh;
    }

    /** Rueckfall fuer PowerToEnergy(), wenn ein ganzer Chunk (Monat oder Tag) als
     *  FALSE zurueckkam - siehe Kommentar dort. Erst tageweise (AGG_DAY), bei
     *  erneutem FALSE fuer genau diesen Tag aus den 5-Minuten-Rohwerten selbst
     *  integriert (AC_GetLoggedValues, gleicher Kunstgriff wie DaySeries()). */
    private function PowerToEnergyResilientChunk(int $aid, int $vid, int $chunkStart, int $chunkEnd, int $sign): float
    {
        $kwh = 0.0;
        for ($d = strtotime('midnight', $chunkStart); $d < $chunkEnd; $d = strtotime('+1 day', $d)) {
            $dayStart = max($d, $chunkStart);
            $dayEnd = min($chunkEnd, strtotime('+1 day', $d));
            $rows = @AC_GetAggregatedValues($aid, $vid, self::AGG_DAY, $dayStart, $dayEnd, 0);
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    if ($this->RowHasImplausiblePower($row)) {
                        continue;
                    }
                    $avg = (float) $row['Avg'];
                    $part = ($sign > 0) ? max(0.0, $avg) : max(0.0, -$avg);
                    $kwh += $part * 24.0 / 1000.0;
                }
                continue;
            }
            // Auch der einzelne Tag scheitert - aus den 5-Minuten-Rohwerten selbst
            // integrieren (weniger effizient, aber fuer EINEN Tag vertretbar).
            $series = $this->DaySeries($vid, $dayStart, $dayEnd);
            if (count($series) < 2) {
                continue;
            }
            $intervalHours = ((float) ($series[1][0] - $series[0][0])) / 3600000;
            foreach ($series as [, $w]) {
                $part = ($sign > 0) ? max(0.0, (float) $w) : max(0.0, -(float) $w);
                $kwh += $part * $intervalHours / 1000.0;
            }
        }
        return $kwh;
    }

    /** Start-/Endzeitpunkt der vier Quoten-Zeitraeume, DST-sicher (SUITE.md). */
    private function QuotaPeriodBounds(string $period): array
    {
        $now = time();
        switch ($period) {
            case 'month':
                return [(int) strtotime('first day of this month midnight'), $now];
            case 'year':
                return [(int) mktime(0, 0, 0, 1, 1, (int) date('Y')), $now];
            case 'total':
                // SPAN_YEARS-Grenze wie im Jahresvergleich - "seit Inbetriebnahme"
                // ohne die tatsaechlich fruehste Logzeile separat ermitteln zu
                // muessen.
                return [(int) strtotime('-20 years', $now), $now];
            default:
                return [(int) strtotime('today'), $now];
        }
    }

    /**
     * Autarkiegrad (Anteil des Hausverbrauchs OHNE Netzbezug) und Eigenver-
     * brauchsquote (Anteil der PV-Erzeugung, der NICHT eingespeist wurde) fuer
     * einen der vier Zeitraeume (Dietmar, 23.09.2026: "im Energiefluss...
     * fuer den Tag, Monat, Jahr und Gesamt"). Baut auf denselben Bausteinen
     * wie AutarkyRatioToday()/GridDayEnergyKWh() auf, aber ueber PowerToEnergy()
     * statt 5-Minuten-DaySeries() - sonst waere ein Jahr/Gesamt-Zeitraum bei
     * jeder Anfrage viel zu teuer (siehe PowerToEnergy()-Kommentar). Liefert
     * null je Kennzahl, wenn die noetige Quelle fehlt - keine erfundenen
     * Standardwerte (SUITE.md).
     */
    private function EnergyQuotas(string $period): array
    {
        [$start, $end] = $this->QuotaPeriodBounds($period);
        $devices = $this->GetDevices();
        $gi = $this->primaryGridDevice($devices);

        // resolvePowerValue() MUSS vor dem Lesen von 'usingFallback'/'fallbackPowerID'
        // je Geraet laufen - sie setzt das Flag als Seiteneffekt (Muster:
        // GridDayEnergyKWh() oben).
        foreach ($devices as &$dev) {
            $this->resolvePowerValue($dev);
        }
        unset($dev);

        $pvKWh = 0.0; $hasPv = false;
        foreach ($devices as $dev) {
            if (($dev['function'] ?? '') !== 'pv') {
                continue;
            }
            [$powerID] = $this->archivePowerSource($dev);
            if ($powerID <= 0) {
                continue;
            }
            $hasPv = true;
            $pvKWh += $this->PowerToEnergy($powerID, $start, $end, 1);
        }

        // Batterie Laden/Entladen (23.09.2026, Dietmar: "das gleiche fuer die
        // Batterie") - dieselbe Vorzeichen-Konvention wie beim Netz (Netz +=
        // Einspeisung/-=Bezug, Batterie += Entladen/-=Laden, siehe
        // InverterHubTile-Referenz weiter oben in dieser Datei) - deshalb
        // hier ebenfalls ueber activePowerSign() vereinheitlicht statt den
        // Rohwert direkt zu verwenden. Summiert ueber alle Batterie-Geraete
        // (Mehrfach-Speicher moeglich, analog zur PV-Schleife oben).
        $batteryChargeKWh = 0.0; $batteryDischargeKWh = 0.0; $hasBattery = false;
        foreach ($devices as $dev) {
            if (($dev['function'] ?? '') !== 'battery') {
                continue;
            }
            [$powerID, $sign] = $this->archivePowerSource($dev);
            if ($powerID <= 0) {
                continue;
            }
            $hasBattery = true;
            $batteryDischargeKWh += $this->PowerToEnergy($powerID, $start, $end, $sign > 0 ? 1 : -1);
            $batteryChargeKWh += $this->PowerToEnergy($powerID, $start, $end, $sign > 0 ? -1 : 1);
        }

        $gridImportKWh = null; $gridExportKWh = null;
        $this->SendDebug('EnergyQuotas', sprintf('Zeitraum %s, Netzgerät-Index %s, PV-kWh %.3f', $period, $gi === null ? 'keins' : (string) $gi, $pvKWh), 0);
        if ($gi !== null) {
            // Netz-Kandidaten (0.17.11, Forum Sirkentucky): der primaere Knoten zuerst, danach
            // die uebrigen sichtbaren Netz-Geraete. Ein Wechselrichter-Netzfeld ohne eigenen
            // Zaehler liefert im Archiv nur Nullen und darf einen echten, manuell eingetragenen
            // Netzzaehler nicht verdecken (die Bewertung in collapseToSingleGrid() zieht den
            // Wechselrichter vor). Genommen wird der erste Kandidat mit Energie > 0; liefert
            // keiner Energie, bleibt es beim ersten archivierten (Ergebnis 0,0).
            $candidates = [$gi];
            $overrides = $this->deviceOverrideMap();
            foreach ($devices as $i => $d) {
                if ($i === $gi || ($d['function'] ?? '') !== 'grid') {
                    continue;
                }
                $o = $this->overrideFor($d, $overrides);
                if (($o['enabled'] ?? true) === false) {
                    continue;
                }
                $candidates[] = $i;
            }
            $gridArch = $this->ArchiveID();
            $firstLogged = null;
            foreach ($candidates as $ci) {
                $gd = $devices[$ci];
                [$powerID, $sign] = $this->archivePowerSource($gd);
                // Nicht archivierte Netzvariable: leer lassen statt 0,0 kWh / 100 % Autarkie
                // zu zeigen (Forum Sirkentucky, 28.11.2026).
                if ($powerID <= 0 || $gridArch <= 0 || !@AC_GetLoggingStatus($gridArch, $powerID)) {
                    continue;
                }
                $this->SendDebug('EnergyQuotas', sprintf('Netz-Kandidat %d: Archiv-Variable=%d (Vorzeichen %d), Hauptvariable=%d, Ersatzvariable=%d, Live auf Ersatzquelle=%s, Quelle=%s', $ci, $powerID, $sign, (int) ($gd['powerID'] ?? 0), (int) ($gd['fallbackPowerID'] ?? 0), !empty($gd['usingFallback']) ? 'ja' : 'nein', (string) ($gd['source'] ?? '?')), 0);
                // sign=-1 heisst: Bezug ist bereits negativ im Rohwert (siehe
                // GridDayEnergyKWh()) - vor PowerToEnergy() vereinheitlichen,
                // damit "sign=1" dort immer Bezug meint.
                $imp = $this->PowerToEnergy($powerID, $start, $end, $sign > 0 ? -1 : 1);
                $exp = $this->PowerToEnergy($powerID, $start, $end, $sign > 0 ? 1 : -1);
                if ($firstLogged === null) {
                    $firstLogged = [$imp, $exp];
                }
                if ($imp + $exp > 0.001) {
                    $gridImportKWh = $imp;
                    $gridExportKWh = $exp;
                    break;
                }
            }
            if ($gridImportKWh === null && $firstLogged !== null) {
                [$gridImportKWh, $gridExportKWh] = $firstLogged;
            }
        }

        $houseKWh = null;
        $housePowerID = 0;
        foreach ($devices as $dev) {
            if (($dev['function'] ?? '') === 'house') {
                [$housePowerID] = $this->archivePowerSource($dev);
                break;
            }
        }
        // Energiebilanz als Rueckfall/Plausibilitaetsnetz: Hausverbrauch = PV-
        // Erzeugung + Netzbezug - Netzeinspeisung (Batterie hebt sich ueber eine
        // volle Ladung/Entladung auf, vernachlaessigbar fuer eine Quoten-
        // Kennzahl, nicht fuer die exakte Sankey-Bilanz - dort rechnet
        // PVMonitor praeziser).
        $balanceHouseKWh = ($hasPv && $gridImportKWh !== null) ? max(0.0, $pvKWh + $gridImportKWh - ($gridExportKWh ?? 0.0)) : null;
        if ($housePowerID > 0) {
            $houseKWh = $this->PowerToEnergy($housePowerID, $start, $end, 1);
            // Der Haus-Knoten ist bei vielen Setups ein BERECHNETER Wert ohne
            // durchgaengige eigene Archivhistorie (live bei Dietmar gefunden,
            // 23.09.2026: "Jahr"/"Gesamt" lieferten nur ein paar kWh, obwohl
            // Netzbezug allein schon ein Vielfaches davon war - physikalisch
            // unmoeglich, der Hausverbrauch deckt IMMER mindestens den
            // Netzbezug). Wirkt die direkte Integration unplausibel klein,
            // gilt stattdessen die Energiebilanz.
            if ($balanceHouseKWh !== null && $gridImportKWh !== null && $houseKWh < $gridImportKWh) {
                $houseKWh = $balanceHouseKWh;
            }
        } else {
            $houseKWh = $balanceHouseKWh;
        }

        // Plausibilitaetsnetz statt erfundener 0 % (SUITE.md "keine erfundenen
        // Standardwerte"): Netzbezug kann nie groesser als der Hausverbrauch
        // sein, Einspeisung nie groesser als die PV-Erzeugung - beides
        // physikalisch unmoeglich. Passiert es trotzdem (live gefunden,
        // 23.09.2026, "Gesamt": Einspeisung > Erzeugung, weil PV- und
        // Netzzaehler ueber viele Jahre unterschiedlich lange Archivhistorien
        // haben), bleibt die betroffene Quote lieber leer als eine falsche
        // Zahl zu zeigen.
        $this->SendDebug('EnergyQuotas', sprintf('Zeitraum %s: Bezug=%s, Einspeisung=%s, Haus=%s, PV=%.3f kWh', $period, $gridImportKWh === null ? 'null' : sprintf('%.3f', $gridImportKWh), $gridExportKWh === null ? 'null' : sprintf('%.3f', $gridExportKWh), $houseKWh === null ? 'null' : sprintf('%.3f', $houseKWh), $pvKWh), 0);
        $autarky = null;
        if ($houseKWh !== null && $houseKWh > 0.01 && $gridImportKWh !== null && $gridImportKWh <= $houseKWh) {
            $autarky = max(0.0, min(1.0, 1 - ($gridImportKWh / $houseKWh)));
        }
        $selfConsumption = null;
        if ($hasPv && $pvKWh > 0.01 && $gridExportKWh !== null && $gridExportKWh <= $pvKWh) {
            $selfConsumption = max(0.0, min(1.0, ($pvKWh - $gridExportKWh) / $pvKWh));
        }

        return [
            'period' => $period,
            'autarky' => $autarky,
            'selfConsumption' => $selfConsumption,
            'houseKWh' => $houseKWh,
            'pvKWh' => $hasPv ? round($pvKWh, 2) : null,
            'gridImportKWh' => $gridImportKWh !== null ? round($gridImportKWh, 2) : null,
            'gridExportKWh' => $gridExportKWh !== null ? round($gridExportKWh, 2) : null,
            'batteryChargeKWh' => $hasBattery ? round($batteryChargeKWh, 2) : null,
            'batteryDischargeKWh' => $hasBattery ? round($batteryDischargeKWh, 2) : null,
        ];
    }

    /** Obergrenze fuer eine einzelne Wallbox in den Ladesitzungen (W): alles darueber ist ein Messfehler, nicht Leistung (Forum/Paul 24.10.2026: 42,9 MW). */
    private const WALLBOX_MAX_W = 1_000_000.0;

    private function DaySeries(int $vid, int $from, int $to, float $maxW = 0.0): array
    {
        $arch = $this->ArchiveID();
        if ($arch <= 0 || $vid <= 0 || !IPS_VariableExists($vid) || !AC_GetLoggingStatus($arch, $vid)) {
            return [];
        }
        $agg = @AC_GetAggregatedValues($arch, $vid, 5, $from, $to, 0);
        if (!is_array($agg)) {
            // Store-Checkliste 9g: false nie still als "keine Daten" werten
            $err = error_get_last();
            $this->SendDebug(__FUNCTION__, NRGDASH_Text::t('Archive query failed: variable #%d, %s–%s: %s',
                $vid, date(NRGDASH_Text::t('Y-m-d H:i'), $from), date(NRGDASH_Text::t('Y-m-d H:i'), $to), (string) ($err['message'] ?? NRGDASH_Text::t('unknown'))), 0);
            return [];
        }
        $out = [];
        foreach ($agg as $row) {
            $w = (float) $row['Avg'];
            // Strengere, aufrufspezifische Grenze ($maxW > 0): prueft Max/Min des 5-Minuten-Satzes (nicht nur den verduennten Mittelwert)
            $tooHigh = $maxW > 0.0 && max(abs((float) ($row['Max'] ?? 0)), abs((float) ($row['Min'] ?? 0))) > $maxW;
            if ($tooHigh || $this->RowHasImplausiblePower($row)) {
                $this->SendDebug(
                    __FUNCTION__,
                    NRGDASH_Text::t('Implausible archive value discarded: variable #%d, %s, Max=%s W', $vid, date(NRGDASH_Text::t('Y-m-d H:i'), (int) $row['TimeStamp']), sprintf('%.0f', (float) ($row['Max'] ?? 0))),
                    0
                );
                continue;
            }
            $out[] = [((int) $row['TimeStamp']) * 1000, round($w, 1)];
        }
        usort($out, function ($a, $b) { return $a[0] <=> $b[0]; });
        return $out;
    }

    /**
     * Tage, deren Zaehlerwert weit ueber dem liegt, was die Leistung hergibt, aus der Leistung neu berechnen (0.14.1). Nur Tage ueber 5 kWh
     * werden geprueft; ersetzt wird, wenn der Zaehlerwert mehr als das Dreifache der aus den 5-Minuten-Punkten integrierten Energie plus
     * 2 kWh betraegt und die Leistung mindestens 12 Punkte hat. @return array{0:array,1:array} Balken, korrigierte Tage
     */
    private function CorrectImplausibleCounterDays(array $bars, int $powerID): array
    {
        $fixed = [];
        if ($powerID <= 0) {
            return [$bars, $fixed];
        }
        foreach ($bars as $i => [$day, $kwh]) {
            if ($kwh <= 5.0) {
                continue;
            }
            $ts = strtotime($day . ' 00:00:00');
            if ($ts === false) {
                continue;
            }
            $series = $this->DaySeries($powerID, $ts, min(time(), strtotime('+1 day', $ts)));
            if (count($series) < 12) {
                continue;
            }
            $hours = ((float) ($series[1][0] - $series[0][0])) / 3600000;
            $integral = 0.0;
            foreach ($series as [, $w]) {
                $integral += abs((float) $w) * $hours / 1000;
            }
            if ($kwh > 3 * $integral + 2.0) {
                $bars[$i][1] = round($integral, 2);
                $fixed[] = $day;
            }
        }
        return [$bars, $fixed];
    }

    /**
     * Tages-Energiebalken der letzten 14 Tage bis einschliesslich des
     * gewaehlten Tages. Quelle type-neutral: bevorzugt wird die ERSTE
     * archivierte Zaehler-Variable (Aggregationstyp 1) unter allen
     * `ID`-Feldern des Geraets - bei Countern liefert AC_GetAggregatedValues
     * je Periode direkt den Verbrauch (Avg-Feld, IPS-Konvention). Gibt es
     * keinen Zaehler, wird die Leistung integriert (Tages-Mittel x 24 h) -
     * eine Naeherung, die die Seite auch so kennzeichnet.
     */
    private function DailyEnergyBars(array $d, int $dayStart, bool $integrate = true): array
    {
        $arch = $this->ArchiveID();
        if ($arch <= 0) {
            return ['bars' => [], 'unit' => '', 'approx' => false];
        }
        $from = strtotime('-13 day', $dayStart);
        $to = min(time(), strtotime('+1 day', $dayStart));

        // Zaehler suchen (type-neutral ueber alle ID-Felder, powerID zuletzt).
        $counterID = 0;
        foreach ($d as $field => $val) {
            if ($field === 'instanceID' || $field === 'powerID' || !preg_match('/ID$/', $field) || !is_numeric($val)) {
                continue;
            }
            $vid = (int) $val;
            // Leistungsvariablen sind KEINE Energiezaehler, auch wenn sie im Archiv als "Zaehler" eingestellt sind
            // (Forum Horst, 18.10.2026: "Energie heute 55.282 kWh", Variable IEC_POWER in W, als Zaehler archiviert -
            // die Tagessumme der Zaehler-Zuwaechse in W wurde als kWh angezeigt).
            if ($vid > 0 && IPS_VariableExists($vid) && AC_GetLoggingStatus($arch, $vid)
                && (int) AC_GetAggregationType($arch, $vid) === 1
                && $this->IsEnergyCounterVariable($vid, $field)) {
                $counterID = $vid;
                break;
            }
        }

        $bars = [];
        if ($counterID > 0) {
            $agg = @AC_GetAggregatedValues($arch, $counterID, 1, $from, $to, 0);
            if (is_array($agg)) {
                foreach ($agg as $row) {
                    $bars[] = [date('Y-m-d', (int) $row['TimeStamp']), round((float) $row['Avg'], 2)];
                }
            }
            // Einheit vom Profil des Zaehlers uebernehmen (Anbieter-Hoheit); Wh werden zu kWh umgerechnet.
            $unit = trim($this->VariableSuffix($counterID));
            if (strcasecmp($unit, 'Wh') === 0) {
                foreach ($bars as &$barRow) {
                    $barRow[1] = round($barRow[1] / 1000, 3);
                }
                unset($barRow);
                $unit = 'kWh';
            }
            usort($bars, function ($a, $b) { return strcmp($a[0], $b[0]); });
            // Unplausible Zaehlerspruenge (Fund 20.11.2026: ein Zaehler sprang 12 Minuten auf 54,6 kWh und zurueck, das Archiv zaehlte
            // den Sprung als 54,8 kWh Tagesverbrauch einer Lichtgruppe): Tage mit Zaehlerwert weit ueber der Leistung werden aus der Leistung berechnet.
            $fixed = [];
            if ($unit === '' || strcasecmp($unit, 'kWh') === 0) {
                $powerForCheck = (int) (!empty($d['usingFallback']) ? ($d['fallbackPowerID'] ?? 0) : ($d['powerID'] ?? 0));
                [$bars, $fixed] = $this->CorrectImplausibleCounterDays($bars, $powerForCheck);
            }
            return ['bars' => $bars, 'unit' => ($unit !== '' ? $unit : 'kWh'), 'approx' => false, 'name' => IPS_GetName($counterID), 'fixedDays' => $fixed];
        }

        // Mitglieder-Verlauf (0.14.0): nur echte Zaehler, keine Integration der Leistung (waere 14 Archivabfragen je Mitglied)
        if (!$integrate) {
            return ['bars' => [], 'unit' => '', 'approx' => false];
        }

        // Gleiche Fallback-Logik wie in BuildDetailPayload() - siehe Kommentar
        // dort (Fund 28.08.2026). Integration UEBER die bereits sanitisierte
        // DaySeries() (5-Minuten-Punkte, siehe IMPLAUSIBLE_POWER_W dort) statt
        // einer einzelnen Tages-Durchschnitts-Abfrage - eine Tages-Aggregation
        // mit period=1 gewichtet jeden archivierten Rohwert gleich stark,
        // ein einzelner defekter Ausreisser (Fund 01.09.2026: 261.554.185 W
        // nachts) zieht dadurch den GESAMTEN Tageswert absurd hoch. Ueber die
        // 5-Minuten-Reihe integriert bleibt ein bereits verworfener Ausreisser
        // (dort behandelt) tatsaechlich draussen, statt nur verduennt zu sein.
        $powerID = (int) (!empty($d['usingFallback']) ? ($d['fallbackPowerID'] ?? 0) : ($d['powerID'] ?? 0));
        if ($powerID > 0 && IPS_VariableExists($powerID) && AC_GetLoggingStatus($arch, $powerID)) {
            for ($ts = $from; $ts < $to; $ts = strtotime('+1 day', $ts)) {
                $dayEnd = min($to, strtotime('+1 day', $ts));
                $series = $this->DaySeries($powerID, $ts, $dayEnd);
                if (count($series) < 2) {
                    continue;
                }
                $intervalHours = ((float) ($series[1][0] - $series[0][0])) / 3600000;
                $kwh = 0.0;
                foreach ($series as [, $w]) {
                    $kwh += abs((float) $w) * $intervalHours / 1000;
                }
                $bars[] = [date('Y-m-d', $ts), round($kwh, 2)];
            }
            usort($bars, function ($a, $b) { return strcmp($a[0], $b[0]); });
            return ['bars' => $bars, 'unit' => 'kWh', 'approx' => true];
        }
        return ['bars' => [], 'unit' => '', 'approx' => false];
    }

    /**
     * Ist diese Variable plausibel ein Energiezaehler (kWh/Wh/MWh)? Nein bei Leistungseinheit (W, kW, MW, VA, kVA),
     * nein bei Feldern namens ...Power...; ohne Einheit entscheidet der Variablenname ("Power", "Leistung", "Watt"
     * sind keine Zaehler). Im Zweifel bleibt das bisherige Verhalten (Zaehler).
     */
    private function IsEnergyCounterVariable(int $vid, string $field): bool
    {
        if (preg_match('/power|leistung/i', $field)) {
            return false;
        }
        $unit = strtolower(trim($this->VariableSuffix($vid)));
        if (in_array($unit, ['wh', 'kwh', 'mwh'], true)) {
            return true;
        }
        if (in_array($unit, ['w', 'kw', 'mw', 'va', 'kva', 'var', 'kvar'], true)) {
            return false;
        }
        return !preg_match('/power|leistung|watt/i', (string) IPS_GetName($vid));
    }

    /** Profil-Suffix einer Variablen (z.B. " kWh"), leer wenn keins. */
    private function VariableSuffix(int $vid): string
    {
        $v = IPS_GetVariable($vid);
        $profile = $v['VariableCustomProfile'] !== '' ? $v['VariableCustomProfile'] : $v['VariableProfile'];
        if ($profile !== '' && IPS_VariableProfileExists($profile)) {
            return (string) IPS_GetVariableProfile($profile)['Suffix'];
        }
        // Symcon 8+: Einheit steht ohne Profil in der Darstellung (SUFFIX).
        $pres = $v['VariableCustomPresentation'] ?? null;
        if (is_array($pres) && isset($pres['SUFFIX']) && is_string($pres['SUFFIX'])) {
            return $pres['SUFFIX'];
        }
        return '';
    }
}
