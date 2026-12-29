<?php

declare(strict_types=1);

/**
 * NRGDashboardPVMonitor - Zeitreihen-Kachel (Phase 3 des NRGDashboard-Verbunds).
 * Übergabe von InverterHubMonitor (25.-27.07.2026): Diagnose-Logik bleibt bei
 * InverterHub (siehe NRGDashboardTile::discoverDiagnostics()), die
 * Zeitreihen-DARSTELLUNG wandert hierher. InverterHubMonitor bleibt parallel
 * voll nutzbar - kein Sofort-Abriss.
 *
 * Erste Ausbaustufe (27.07.2026): nur Reiter "PV & Einstrahlung", nur
 * Ansicht "Tag (Verlauf)" - exakt der Funktionsumfang, den InverterHub in
 * seiner Übergabe-Nachricht als Referenz beschrieben hat. Weitere Reiter
 * (MPP-Tracker/Batterie/Strompreis) und Ansichten (Woche/Monat/Jahr/Gesamt)
 * folgen in weiteren Runden - bewusst nicht in einem Schritt, um jede Stufe
 * live verifizieren zu können (Verbund-Arbeitsweise dieser Sitzung).
 */
require_once __DIR__ . '/../libs/ModuleBase.php';
require_once __DIR__ . '/../libs/ForeignDiscovery.php';
require_once __DIR__ . '/../libs/FormStatus.php';
require_once __DIR__ . '/../libs/NRGDASH_Text.php';
require_once __DIR__ . '/../libs/Push.php';
require_once __DIR__ . '/../libs/Delta.php';

class NRGDashboardPVMonitor extends IPSModule
{
    use NRGDashModuleBase;
    use NRGDashForeignDiscovery;
    use NRGDashFormStatus;
    use NRGDashPush;

    private const HOOK_PATH = '/hook/nrgdashpvmonitor';
    private const FN_PREFIX = 'NRGDASHPVMON_';

    private const ARCHIVE_GUID     = '{43192F0B-135B-4CE7-A0A7-1475603F3060}';
    private const PVF_GUID         = '{257DD4E8-9705-462E-89FC-56D0A1038353}';
    private const INVERTERHUB_GUID = '{BBE2C593-1A91-426D-A714-29A9C7E87589}';
    private const IHUBMON_GUID     = '{7B1F9A34-6C52-4E8D-9A1B-4F3E2D7C6A19}';
    private const TIBBER_GUID      = '{E92F62F4-88A6-4C6E-9F0D-E76C3B1C9A01}';
    // NRG-Stack Börsenpreis (SPOT_GetPriceCurve 1.0, basis='spot', 13.09.2026)
    private const SPOT_GUID        = '{11BBF147-16A1-4332-82A3-29BB31154D03}';
    private const METERHUB_GUID    = '{BAB8E05C-9150-43B9-9F2B-E5215FA54F0A}';
    private const LOCATION_GUID    = '{45E97A63-F870-408A-B259-2933F7EABF74}';
    private const EMS_GUID         = '{31C61A7B-28C4-4F97-9651-1A64B3469E3C}';
    private const LFC_GUID         = '{DC5AD508-507F-40EA-8630-0959AED83050}';
    private const STROMGEDACHT_GUID = '{D5A8C3A1-2222-4A55-8888-123456789003}';
    private const AGG_5MIN         = 5;
    private const AGG_DAY          = 1;
    private const AGG_HOUR         = 0;
    private const WINDOW_DAYS      = 3;
    private const SPAN_YEARS       = 5;
    private const SUN_MARGIN_SEC   = 3600;
    // Sanity-Obergrenze fuer archivierte Leistungswerte (01.09.2026, Fund
    // bei NRGDashboardTile: 261.554.185 W nachts durch einen Modbus-TID-Bug
    // bei InverterHub, hat dort einen Tagesbalken auf 2204,91 kWh statt eines
    // plausiblen Werts gezogen - derselbe Fehlermechanismus betrifft hier
    // DailyEnergyMap()/MonthlyEnergyMap(), da beide unveraendert AC_
    // GetAggregatedValues()-Tages-/Monats-Mittelwerte in kWh hochrechnen).
    // Bewusst KEIN anlagenspezifischer Wert (CLAUDE.md Kernprinzip 2) -
    // urspruenglich 1 MW, war aber selbst unausgesprochen anlagenspezifisch:
    // Solarpark Hofweier liefert live legitim >1 MW (18.09.2026, Fund
    // MeterHub-Sitzung, siehe NRGDashboardTile::IMPLAUSIBLE_POWER_W fuer den
    // vollen Befund). 50 MW ist fuer jede reale Anlage implausibel, faengt
    // den urspruenglichen Defektwert (261.554.185 W) weiterhin klar ab.
    private const IMPLAUSIBLE_POWER_W = 50_000_000.0;

    /**
     * NACHTRAG 01.09.2026 (Dietmar: "Passt aber immer noch nicht die
     * Anzeige!" - der erste Ausreisser-Fix pruefte nur 'Avg', das verduennt
     * einen einzelnen Ausreisser aber ueber Tag/Monat so stark, dass er
     * unauffaellig unter der Implausibilitaetsgrenze bleibt (261.554.185 W
     * wurden als Tages-Avg zu 91.871 W, als Monats-Avg noch viel kleiner -
     * beides < 1 MW, der Fix griff also gar nicht). 'Max'/'Min' derselben
     * Aggregationszeile enthalten dagegen den tatsaechlichen Rohwert
     * UNVERDUENNT, auch bei grober Aggregation (Monat/Jahr) - das ist die
     * richtige Pruefstelle, nicht 'Avg'.
     */
    private function RowHasImplausiblePower(array $row, float $factor = 1.0): bool
    {
        $max = isset($row['Max']) ? abs((float) $row['Max']) * $factor : 0.0;
        $min = isset($row['Min']) ? abs((float) $row['Min']) * $factor : 0.0;
        return max($max, $min) > self::IMPLAUSIBLE_POWER_W;
    }

    /**
     * Tagesenergie in kWh aus den Rohwerten, OHNE die unplausiblen Messwerte (15.11.2026, Dietmar: August 2026 im
     * Jahresvergleich falsch; am 28.08. stand ein einzelner Wert von 174.369.457 W ueber 45 s im Archiv, 25,29 kWh echter
     * Ertrag laut SEMS+ 25,30 kWh). Bisher wurde der ganze Tag verworfen, der echte Ertrag dieses Tages fehlte dann. Jetzt
     * zaehlt nur der fehlerhafte Messwert nicht (seine Dauer traegt 0 bei), der Rest des Tages bleibt.
     * Rueckgabe null, wenn keine Rohwerte lesbar sind (dann bleibt der Tag verworfen).
     */
    private function DayKwhWithoutImplausible(int $aid, int $vid, int $timestamp, float $factor): ?float
    {
        $d = strtotime(date('Y-m-d 00:00:00', $timestamp));
        $e = strtotime('+1 day', $d);
        $raw = @AC_GetLoggedValues($aid, $vid, $d, $e, 0);
        if (!is_array($raw) || count($raw) === 0) {
            return null;
        }
        $sum = 0.0;
        foreach ($raw as $r) {
            $w = (float) ($r['Value'] ?? 0) * $factor;
            if (!is_finite($w) || abs($w) > self::IMPLAUSIBLE_POWER_W) {
                continue;
            }
            $t = max((float) $r['TimeStamp'], (float) $d);
            $len = min((float) $r['TimeStamp'] + (float) ($r['Duration'] ?? 0), (float) $e) - $t;
            if ($len <= 0) {
                continue;
            }
            $sum += $w * $len;
        }
        $kwh = $sum / 3600.0 / 1000.0;
        return (is_finite($kwh) && $kwh >= 0) ? $kwh : null;
    }

    /** Manuell gewaehlte Einheit (0 automatisch, 1 Watt, 2 Kilowatt) fuer die Variable, falls sie die PV-, Batterie-, Netz- oder MPPT-Variable ist. */
    private function PowerUnitOverride(int $vid): int
    {
        if ($vid <= 0) {
            return 0;
        }
        $roles = [['PvPowerUnit', 'PvPowerID'], ['BatPowerUnit', 'BatPowerID'], ['GridPowerUnit', 'GridPowerID']];
        foreach ($roles as [$unitProp, $role]) {
            $u = $this->readIntProperty($unitProp, 0);
            if ($u > 0 && $this->$role() === $vid) {
                return $u;
            }
        }
        $u = $this->readIntProperty('MpptPowerUnit', 0);
        if ($u > 0 && in_array($vid, array_map('intval', array_values($this->MpptPowerIDs())), true)) {
            return $u;
        }
        return 0;
    }

    /** Zwischenspeicher fuer PowerUnitFactor() (je Anfrage). */
    private array $powerFactorCache = [];

    /**
     * Faktor von der Einheit der Variablen nach Watt (24.10.2026, Forum power1625: eine Batterie-Variable in kW wurde als Watt gelesen und
     * zeigte ±0,004 kW): der Profil-/Darstellungs-Suffix "kW" ergibt 1000, "MW" 1000000, alles andere 1 (W, %, W/m², °C usw. bleiben
     * unveraendert). Bewusst nur ein genau passender Suffix, kein Raten ueber den Namen.
     */
    private function PowerUnitFactor(int $vid): float
    {
        if (isset($this->powerFactorCache[$vid])) {
            return $this->powerFactorCache[$vid];
        }
        $f = 1.0;
        // Manuelle Einheit hat Vorrang (Formular "Einheit ..."): gilt fuer die jeweils verwendete Variable der Rolle (auch automatisch gefundene)
        $override = $this->PowerUnitOverride($vid);
        if ($override === 1) {
            return $this->powerFactorCache[$vid] = 1.0;
        }
        if ($override === 2) {
            return $this->powerFactorCache[$vid] = 1000.0;
        }
        if ($vid > 0 && IPS_VariableExists($vid)) {
            $v = IPS_GetVariable($vid);
            $suffix = '';
            $profile = ($v['VariableCustomProfile'] ?? '') !== '' ? $v['VariableCustomProfile'] : ($v['VariableProfile'] ?? '');
            if ($profile !== '' && IPS_VariableProfileExists($profile)) {
                $suffix = (string) IPS_GetVariableProfile($profile)['Suffix'];
            } else {
                $pres = $v['VariableCustomPresentation'] ?? null;
                if (is_array($pres) && isset($pres['SUFFIX']) && is_string($pres['SUFFIX'])) {
                    $suffix = $pres['SUFFIX'];
                }
            }
            $t = strtolower(trim($suffix));
            if ($t === 'kw') {
                $f = 1000.0;
            } elseif ($t === 'mw') {
                $f = 1000000.0;
            }
        }
        return $this->powerFactorCache[$vid] = $f;
    }

    private const DEF_BACKGROUND = -1;

    /**
     * Farbschemata der Bilanz je Serie (Schluessel wie BALANCE_SERIES in module.html); "soc" leer = Beschriftungsfarbe des Themes.
     * 0 Farbkreis: Sonne Gelb, Netz Blau, Batterie Rot, Wege als Mischfarben. 1 Klassisch: die urspruenglichen Farben (bis 0.10.3), fuer spaeter dazugekommene
     * Posten ergaenzende Toene. 2 Farbenblind-freundlich: Palette nach Okabe und Ito, unterscheidbar auch bei Rot-Gruen-Schwaeche.
     */
    private const BALANCE_PALETTES = [
        0 => ['netzbezug' => '#2E86DE', 'batterieentladungNetz' => '#9B51E0', 'batterieentladungPv' => '#F26B1D', 'direktverbrauch' => '#F7C600', 'batterieladung' => '#F26B1D', 'netzladung' => '#9B51E0', 'netzeinspeisung' => '#34B36B', 'netzeinspeisungBatterie' => '#E0457B', 'soc' => ''],
        1 => ['netzbezug' => '#FF2600', 'batterieentladungNetz' => '#B36B00', 'batterieentladungPv' => '#FF9300', 'direktverbrauch' => '#4F8F00', 'batterieladung' => '#945200', 'netzladung' => '#8E2330', 'netzeinspeisung' => '#FFFB00', 'netzeinspeisungBatterie' => '#FF5FA2', 'soc' => ''],
        2 => ['netzbezug' => '#0072B2', 'batterieentladungNetz' => '#56B4E9', 'batterieentladungPv' => '#E69F00', 'direktverbrauch' => '#F0E442', 'batterieladung' => '#E69F00', 'netzladung' => '#56B4E9', 'netzeinspeisung' => '#009E73', 'netzeinspeisungBatterie' => '#CC79A7', 'soc' => ''],
    ];

    /** Einzelfarben im Formular: Property => Serien, die diese Farbe bekommen (Laden und Entladen einer Herkunft teilen sich eine). */
    private const BALANCE_COLOR_GROUPS = [
        'ColorBalNetzbezug'  => ['netzbezug'],
        'ColorBalDirekt'     => ['direktverbrauch'],
        'ColorBalEinspeisung' => ['netzeinspeisung'],
        'ColorBalBatPv'      => ['batterieladung', 'batterieentladungPv'],
        'ColorBalBatNetz'    => ['netzladung', 'batterieentladungNetz'],
        'ColorBalEinspBat'   => ['netzeinspeisungBatterie'],
        'ColorBalSoc'        => ['soc'],
    ];
    private const DEF_FONT       = 'system';
    private const DEF_ENGINE     = 'echarts';

    /**
     * Texte der Kachel (module.html): englische Quelltexte, die dort mit tr('...') benutzt werden. PHP liefert die
     * Übersetzungen als Tabelle (window.NRGDASH_TEXTS), siehe NRGDASH_Text::kachelHtml(); der Prüfstand
     * .tools/locale-pruefen.php vergleicht diese Liste mit module.html und locale.json.
     */
    private const TILE_TEXTS = [
        'en-GB',
        'Grid import',
        'Battery discharge (grid)',
        'Battery discharge (PV)',
        'Direct consumption',
        'Battery charging (PV)',
        'Battery charging (grid)',
        'Grid feed-in',
        'Grid feed-in (battery)',
        'Battery state of charge (SOC)',
        'Yesterday',
        'Today',
        'Tomorrow',
        'Day before yesterday',
        'Week %s, %s',
        'MPPT %s',
        'Battery power',
        'PV expected',
        'PV generation',
        'Irradiance',
        'Jan',
        'Feb',
        'Mar',
        'Apr',
        'May',
        'Jun',
        'Jul',
        'Aug',
        'Sep',
        'Oct',
        'Nov',
        'Dec',
        'January',
        'February',
        'March',
        'April',
        'June',
        'July',
        'August',
        'September',
        'October',
        'November',
        'December',
        'Mon',
        'Tue',
        'Wed',
        'Thu',
        'Fri',
        'Sat',
        'Sun',
        'Monday',
        'Tuesday',
        'Wednesday',
        'Thursday',
        'Friday',
        'Saturday',
        'Sunday',
        'DD/MM',
        'DD/MM/YYYY',
        'Shrink chart again',
        'Enlarge chart to tile size',
        'MPPT %s expected',
        'Battery SOC',
        'Day %s',
        'Month %s',
        'Year %s',
        'DD MON',
        '%s h',
        'Spot price (net)',
        'Spot price (net, excluding taxes and grid fees)',
        '(negative)',
        '(hourly value)',
        'Spot price: %s',
        'Spot price: Energy-Charts.info (Fraunhofer ISE), data Bundesnetzagentur | SMARD.de',
        'Spot price: aWATTar',
        'Spot price: EPEX Spot, published on the ENTSO-E Transparency Platform',
        'Spot price: Tibber price overview',
        'Electricity price',
        'Grid import (avg kW)',
        'Time range without import data!',
        'Electricity price: %s',
        'Avg power',
        'Costs: %s',
        'DD/MM/YYYY HH:mm',
        'Automatic',
        'PV self-consumption (charge)',
        'Charge from grid',
        'Self-consumption (discharge)',
        'Standby',
        'Feed in',
        'Backup',
        'Grid Rewards (Tibber)',
        'Hold battery (grid import)',
        '%s with %s kW',
        'Switching power %s kW',
        'Battery spared: energy will be needed later up to %s ct/kWh',
        'Battery spared: energy will be needed later up to %s ct/kWh, import now %s ct/kWh',
        'Charging window: approx. %s EUR saved vs. average price (%s instead of %s ct/kWh)',
        'Charging window: approx. %s EUR extra cost vs. average price (%s instead of %s ct/kWh)',
        'Super green — use preferentially',
        'Green — as usual',
        'Yellow',
        'Orange — reduce',
        'Red — avoid',
        'State %s',
        'Dry run - plan will not be executed',
        'Observing only - %s',
        'Observing only',
        'Grid charging saves approx. %s EUR vs. average price',
        'Battery SOC (planned)',
        'Load',
        '◀ History',
        'Outlook ▶',
        'Power – %s',
        'SOC – %s',
        'Limit %s kW',
        '§51 obligation',
        'No balance data for this period',
        'Sum',
        'Place %s of %s',
        'Average',
        'Expected',
        'Total yield',
        'Specific plant yield',
        'Cumulative',
        'For the specific plant yield (kWh/kWp), please install the forecast module or enter the plant capacity manually below.',
        'Add previous-year values',
        'Set expected output',
        'For months without meter history in the archive (e.g. before commissioning) - only takes effect where the archive itself provides no value. Empty field = no addition for this month. Choosing/typing a year that already has an addition loads its values for editing.',
        'Year',
        'Cancel',
        'Save',
        'Saving…',
        'No PV power variable found - choose “PV power” in the form (with several InverterHub instances nothing is guessed) or add previous-year values',
        'No yield data found in the archive',
        'The forecast knows no expected annual yield (only a 3-day weather forecast) - the specific annual yield and the monthly distribution have to be estimated here. Only the plant capacity (kWp) can be supplied by the forecast.',
        'Specific annual yield (kWh/kWp)',
        'Plant capacity (kWp)',
        'Take plant capacity from forecast module (%s kWp)',
        'Monthly distribution (%, sum must be 100) - e.g. derive it from the past actual history via "Suggest from average":',
        'Suggest from average',
        'Sum: %s %',
        'Daily consumption',
        'Daily yield',
        'Consumption',
        'Generation',
        'Monthly consumption',
        'Monthly yield',
        'Yearly consumption',
        'Yearly yield',
        'Overall consumption',
        'Overall yield',
        'State of charge: %s',
        'Balance',
        'Battery discharge',
        'Self-sufficiency rate',
        'Direct consumption rate',
        'Total grid import %s: %s for the house and %s for battery charging (counts neither as consumption nor as yield). Of the battery discharge, %s comes from grid charging (does not count as self-sufficient).',
        'The grid feed-in from the battery (%s) counts neither as consumption nor as yield.',
        'For %s day the origin of the battery charging has not been split yet; it is being recalculated in the background.',
        'For %s days the origin of the battery charging has not been split yet; it is being recalculated in the background.',
        'Other consumption',
        'fed in %s kWh / drawn %s kWh',
        'PV & irradiance',
        'Photovoltaics',
        'shaded red: negative spot price (§ 51 EEG, no feed-in tariff)',
        'No spot prices available for this day (retrospective only from the installation of “%s” 0.2.0, tomorrow from about 12:45)',
        'No price curve available - install Tibber Grid Rewards or %s',
        'No MPPT strings found - check the PV string group in InverterHub or choose the variables in the form',
        'No battery variable found - select “Data source” in the form or install InverterHub',
        'Loading daily plan…',
        'Loading retrospective…',
        'Scenario comparison not available',
        'Loading scenarios…',
        'No scenario data received',
        'No InverterHubEnergy instance found - select “Data source” in the form or install InverterHubEnergy',
        'Please choose a from/to date',
        'Loading…',
        'Loading balance…',
        'Loading year comparison…',
        'Loading energy balance…',
        'No energy data for this period',
        'No archive data for this day',
        'No EMS daily plan available - install/configure EMS (contract EMS_GetDayPlan, from EMS 0.22.0)',
        'Sending…',
        'No response - the editor works in the WebFront, not on the standalone web page (IPSView/browser).',
        'Saved. The plan is being reloaded and recalculates within about 30 seconds.',
        '%s past entry was removed.',
        '%s past entries were removed.',
        'Error',
        'The plan was changed in the meantime - current entries loaded, changes discarded. Please enter again.',
        'Not saved - please check the notes on the entries.',
        'Every day',
        'Loading manual entries…',
        'Manual entries – %s',
        'Not available.',
        'Edit',
        'Save and finish',
        'Finish editing',
        'Refreshing…',
        'Refresh immediately',
        'Drag a time range in the chart, then choose the action. Drag the edges = lengthen/shorten, drag the bar = move. Takes precedence over the automatic planning, but not over § 14a and Grid Rewards; no discharging into the grid.',
        'Entered time ranges appear as bars in the chart. “Edit” enables dragging in the chart.',
        'Power in W, 0 = as much as possible',
        'W (0 = as much as possible)',
        'Delete',
        'Done',
        'Not saved yet.',
        '%s further entry lies on other days and remains unchanged.',
        '%s further entries lie on other days and remain unchanged.',
        'Discard',
        'This tab bar tidies itself up',
        'Not like any other PV monitoring: tabs without a suitable data source are hidden completely – if a battery storage or a wall box is added later, for example, the tab appears by itself, without any setting having to be changed anywhere. Tabs with a source but currently without current data turn slightly red – so you see immediately what is currently stuck.',
        'The bar floats instead of eating space',
        'The double arrow next to the time control expands and collapses the tab bar. It lays itself OVER the standing chart instead of shifting the layout, and collapses again by itself after a tab has been chosen. Behind the arrow wait four selectable animations – including a physically simulated “suction into a black hole” with 20 particles on spiral paths.',
        'Little suns that know what the weather will be',
        'Little suns travel along the time axis between sunrise and sunset – their height shows the real position of the sun. If a forecast module is installed, size and brightness are additionally coupled to the forecast PV power: on a cloudy morning the suns appear pale, not radiant. Also visible in the daily plan tab.',
        'The tab is only called what it can do',
        'Without a connected irradiance sensor, the first tab is simply called “Photovoltaics” instead of “PV & irradiance” – the label never promises more than the installation actually delivers.',
        'Legends that calculate along',
        'Behind PV generation and grid import there are continuously updated daily, monthly and yearly kWh figures that always refer to the day CURRENTLY DISPLAYED – when you page back, they recalculate live. For grid import, real meter readings of the billing meter are preferred where available.',
        'The spot price is not your electricity price',
        'The curve in the electricity price tab shows the day-ahead spot price per quarter-hour (from about 1 pm also for tomorrow, determined at 12 noon in the power exchange auction) – the pure wholesale price, net, without grid fees, taxes and levies. Your actual purchase price is considerably higher; with Tibber it additionally appears as a curve of its own, otherwise it only appears on your electricity bill. If the chosen source only delivers hourly values, a price is spread evenly over four quarter-hours – a single negative quarter-hour can get lost in it.',
        'Red areas: negative spot prices',
        'Quarter-hours shaded red had a negative spot price – there was more electricity in the grid than demand, mostly at midday with plenty of sun and wind. For PV installations commissioned from 25.02.2025, the feed-in tariff does not apply in these quarter-hours (§ 51 EEG, “Solarspitzengesetz”); EMS then preferably directs the electricity into the battery, heat pump or car instead of into the grid. Older installations are affected differently or not at all, depending on size/year of construction – this is not legal advice, just a pointer to what the red area is based on.',
        'Honest gaps instead of invented zeros',
        'Some billing meters (e.g. Inexogy) only archive with a delay of 15–45 minutes. Instead of silently showing this gap as zero consumption, the electricity price tab marks the affected time range with hatching as “Time range without import data!” – better honestly incomplete than falsely complete. Past days come from the archive of the price module and only reach back to its installation; which source (Energy-Charts, EPEX Spot/ENTSO-E, Tibber price overview or aWATTar) that is, is shown below the chart.',
        'Also usable outside the dashboard',
        'This tile additionally runs as a standalone web page via an automatically registered WebHook (address in the documentation panel) – ideal for IPSView or any browser tab, with automatic refresh every 30 seconds.',
        'Show introduction tour',
        'Back',
        'Next',
        '✓ Understood, do not show again',
        'Day (history)',
        'Week (energy)',
        'Month (energy)',
        'Year (energy)',
        'All time (energy)',
        'Custom',
        'Forward',
        'Show/hide tab bar',
        'MPP tracker',
        'Battery',
        'Energy balance',
        'Year comparison',
        'Daily plan',
        'Scenarios',
        'avg kW',
        '%s (planned)',
        '%s (charged)',
        'planned charging',
        'charged',
        'calibrating',
        'Day',
        'Plan from',
        'Period',
        'This day only',
        'With next day',
        '%s (%d of %d)',
        'Plan %s',
        'Earlier days',
        'Later days',
        'House consumption since this plan',
        'Solar power since this plan',
        'Charged from the grid',
        'State of charge: measured minus planned',
        'Forecast %s kWh, %s to %s',
        'Cautious forecast %s kWh',
        'on average at %s ct/kWh',
        'No significant grid charging',
        'at %s: %s %% instead of %s %%',
        'No measurements after this plan yet',
        '%s point',
        '%s points',
        'Electricity price and decision',
        'The bar below the curve shows what the EMS intended from the selected plan onwards.',
        'Price',
        'Price estimated, plan still open',
        'Grid charging',
        'Hold',
        'Other',
        'Still open, prices missing',
        'Before this plan',
        'Battery state of charge',
        'Planned is the course the EMS expected with this plan.',
        'Measured',
        'Planned',
        'House consumption',
        'Average power per quarter-hour, calculated from grid, battery and solar power. Includes everything behind the grid connection.',
        'Forecast of this plan',
        'Forecast',
        'Solar power',
        'The EMS plans with the cautious forecast so that the battery does not wait for sun that fails to appear.',
        'Cautious forecast',
        'Average forecast',
        'How the plan changed',
        'Each row is one plan, the earliest at the top. Where the colour changes from row to row, the EMS replanned. Empty on the right: prices were still missing. Click a row to select it.',
        'Values as a table',
        'Time',
        'Plan',
        'Price ct',
        'Charge planned %',
        'measured %',
        'House forecast kW',
        'measured kW',
        'Solar cautious kW',
        '* Price estimated',
        'As of %s',
        'Loading …',
        'No connection to the module. Please reload the visualization.',
        '%s (estimated)',
        'Measurements are missing because these values of the inverter are not logged: %s',
        'grid',
        'PV',
        'battery',
        'state of charge',
        'Review',
    ];

    private const FORUM_URL = 'https://community.symcon.de/t/modul-nrg-stack-dashboard-energiefluss-kachel-3d-karte-verlaufs-charts-fuer-den-ganzen-verbund/144394';
    private const LICENSE_URL = 'https://github.com/DG65/NRGDashboard/blob/ems-integration/LICENSE';
    private const PAYPAL_URL = 'https://paypal.me/DietmarGureth';

    // Verbund-Formularkonvention (EMS/SUITE.md "Einheitliche Formular-Optik",
    // Muster NRGDashboardMap/Topology/Tile) - bislang fehlte hier die Haelfte
    // "Was ist Neu" (nur der GitHub-Hinweis existierte). NEWS_VERSION bei
    // jeder nutzersichtbaren Aenderung erhoehen.
    // Versionsweise statt EINER flachen Liste (Dietmar, 23.09.2026: "nur die
    // Neuerungen zwischen der zuletzt verwendeten und der nun installierten
    // Version anzeigen") - newsBanner() zeigt jeden Schluessel-Eintrag, dessen
    // Version NEUER ist als das zuletzt bestaetigte Attribut SeenNews (siehe
    // dort), gruppiert nach Version. Die alte, gewachsene Liste bleibt als EIN
    // Eintrag unter ihrer letzten Vergabe ('0.10.13') erhalten statt sie
    // nachtraeglich (und unzuverlaessig) pro Zeile einer Version zuzuordnen -
    // neue Eintraege ab jetzt bekommen ihre EIGENE Versionsnummer als Schluessel.
    private const NEWS_VERSIONS = [
        '0.18.0' => [
            'New tab “Review”: what the EMS planned on a day and what was then measured (needs EMS 0.120.0 with recording switched on).',
        ],
        '0.10.17' => [
            '🎨 New: choose the colors of the balance yourself (form, Appearance): color scheme “Color wheel”, “Classic” (the original colors) or “Colorblind-friendly”, plus individual colors to override and a button to reset.'
        ],
        '0.10.16' => [
            'Balance (day view): the battery state of charge is shown as a line with its own percentage axis on the right in both panels, can be switched on and off via the legend.'
        ],
        '0.10.15' => [
            'Balance: grid feed-in from the battery is now a quantity of its own (pink/magenta) and counts neither as consumption nor as yield. Previously it was wrongly included in the yield, and the corresponding discharge in the consumption.'
        ],
        '0.10.14' => [
            'Balance: grid charging of the battery now counts neither as consumption nor as yield, but appears as a separate row “Battery charging (grid)” below the battery charging from PV. The daily yield now consists of PV electricity only.',
            'The self-sufficiency rate is calculated with the mix ratio of the battery: electricity that was charged into the battery from the grid does not count as self-sufficient when discharged.',
            'Fix: the grid curve of the balance now comes from the real-time capable grid meter (e.g. PAC2200) instead of the billing meter that archives with a delay, whose quarter-hour values had shifted the curve back by one interval.'
        ],
        '0.10.13' => [
            'Feedback panel now exactly as in MeterHub: a dedicated "To the forum thread" button instead of a plain link text.',
            '💬 The Symcon forum thread is now live - the previous GitHub note in the feedback panel now points there.',
            '🧡 New: "About this module" (license/donation note) at the very bottom of the form; the forum/GitHub note is now a panel of its own that can be dismissed, instead of a plain line.',
            '👋 New: a "What is this module for?" panel at the very top of the form briefly explains what this tile does and what it is good for - meant for first contact, can be dismissed once.',
            'Fix: partner modules (Tibber, PV forecast, EMS, load forecast, StromGedacht, InverterHub) are now also found automatically when there are several instances but only one of them is active - previously, e.g. an additional, switched-off Tibber demo instance blocked the electricity price display completely.',
            'New: in the daily plan, “History” and “Outlook” move left/right along with the red now line, plus an arrow at the left and right chart edge - it is recognizable at a glance which side shows measured values and which a forecast.',
            'New: the chart title at the top centre now shows the name of the active tab - taken 1:1 from the tab bar, no second label to maintain separately.',
            'New: “Switch tabs automatically every 10 s” (instance setting, off by default) - kiosk/demo mode that pages through all visible tabs on its own, e.g. for a demo instance.',
            'New "?" button at the top right shows the introduction tour again at any time - regardless of whether it has been confirmed before. Intended for shared instances (e.g. a demo/showcase instance with a shared login) where every visitor should be able to start the tour themselves.',
            'New: the "+" button at the top right of the chart hides the legend/table/additional bars and lets the chart take up the full tile size - especially helpful in the year comparison with many years, where the growing legend would otherwise keep shrinking the chart. Applies in every tab.',
            'Fix: the tab bar arrow sat too high in the year comparison (below the tile title row) - the time control row, to whose height the arrow is otherwise calibrated, is hidden there. It now follows correctly.',
            'Fix: the year comparison used to discard the whole month as soon as any single archive value in it was implausible - now only the single affected day is dropped, the rest of the month is kept correctly.',
            'Fix: a single faulty archive value (e.g. a communication error in a partner module of the order of magnitude of megawatts on a household installation) used to distort the day view, year comparison and energy balance - such implausible values are now discarded instead of flowing into the display.',
            'New: the “Daily plan” tab shows the EMS charging plan (today + tomorrow) as a timeline - operating mode as a colored background band, plus electricity price, planned battery SOC and PV/load forecast (directly from PV forecast/load forecast, if installed).',
            'New: for grid import, the electricity price tab shows either kWh or average power (kW), including a yellow monthly peak line.',
            'New: the year comparison allows adding previous-year values manually where there is no archive history; the current year/current month are no longer extrapolated incorrectly.',
            'Fix: theme labelling (light/dark) corrected in several charts (solar/battery/electricity price/balance/year comparison).',
        ],
    ];

    /** Produktname des Börsenpreis-Moduls (Eigenname; ohne Umlaut-Literal im Code, damit der Prüfstand sauber bleibt). */
    private function spotModuleName(): string
    {
        return 'B' . mb_chr(0xF6, 'UTF-8') . 'rsenpreis';
    }

    public function Create()
    {
        parent::Create();
        // Gemeinsame Texte aus libs/FormLayout.php und libs/FormStatus.php (NRGDASH_Text): Uebersetzer eintragen, bis das Modul selbst umgestellt ist
        NRGDASH_Text::setzen(fn (string $text): string => $this->Translate($text));

        $this->RegisterPropertyInteger('PvPowerID', 0);
        // Einheit der Leistungsvariablen (24.10.2026): 0 = Automatisch (Profil-Suffix kW/MW), 1 = Watt, 2 = Kilowatt
        $this->RegisterPropertyInteger('PvPowerUnit', 0);
        $this->RegisterPropertyInteger('BatPowerUnit', 0);
        $this->RegisterPropertyInteger('GridPowerUnit', 0);
        // Netzleistung umkehren (24.10.2026, Forum power1625: bei ihm ist Einspeisung "-" und Bezug "+")
        $this->RegisterPropertyBoolean('GridPowerInvert', false);
        $this->RegisterPropertyInteger('MpptPowerUnit', 0);
        $this->RegisterPropertyInteger('IrradianceID', 0);
        $this->RegisterPropertyInteger('TemperatureID', 0);
        $this->RegisterPropertyFloat('TempCoeff', -0.40);
        // GHI->POA-Transposition (23.09.2026, Dietmar: Ecowitt-Wetterstation,
        // horizontal montiert) - Standard AN, weil ein horizontal montierter
        // Einstrahlungssensor bei Wetterstationen der Regelfall ist.
        $this->RegisterPropertyBoolean('IrradianceHorizontal', true);
        $this->RegisterPropertyInteger('PvfInstance', 0);
        $this->RegisterPropertyInteger('BatPowerID', 0);
        $this->RegisterPropertyInteger('GridPowerID', 0);
        $this->RegisterPropertyInteger('SocID', 0);
        $this->RegisterPropertyInteger('Mppt1ID', 0);
        $this->RegisterPropertyInteger('Mppt2ID', 0);
        $this->RegisterPropertyInteger('Mppt3ID', 0);
        $this->RegisterPropertyInteger('Mppt4ID', 0);
        $this->RegisterPropertyInteger('TibberInstance', 0);
        $this->RegisterPropertyInteger('ColorBackground', self::DEF_BACKGROUND);
        // Farben der Bilanz (31.10.2026, Dietmar): Farbschema (0 Farbkreis, 1 Klassisch, 2 Farbenblind-freundlich) und Einzelfarben zum Ueberschreiben (-1 = Farbe des Schemas)
        $this->RegisterPropertyInteger('BalanceColorScheme', 0);
        foreach (array_keys(self::BALANCE_COLOR_GROUPS) as $colorProp) {
            $this->RegisterPropertyInteger($colorProp, -1);
        }
        // Standalone-Webseite (Hook) abschaltbar (09.11.2026, Forum doctee #232):
        // Standard an, damit bestehende Installationen unveraendert laufen.
        $this->RegisterPropertyBoolean('StandaloneEnabled', true);
        $this->RegisterPropertyString('FontFamily', self::DEF_FONT);
        $this->RegisterPropertyString('Engine', self::DEF_ENGINE);
        // Manuelle Angabe statt automatischer Erkennung (Dietmar,
        // 31.07.2026: Recherche ergab, dass Symcon einer Kachel keinen
        // Weg anbietet, das aktuelle Hell/Dunkel-Theme der Oberflaeche zu
        // erkennen - weder CSS-Variable/Klasse noch postMessage/
        // Query-Parameter, prefers-color-scheme spiegelt nur die
        // Betriebssystem-Einstellung, nicht Symcons eigenen Umschalter).
        $this->RegisterPropertyBoolean('LightTheme', false);
        $this->RegisterPropertyBoolean('DarkTheme', false);
        // Automatisches Reiter-Durchschalten (01.09.2026, Dietmar: "die PV
        // Monitor Kachel alle 10 s auf das nächste Diagramm durchschalten
        // lassen") - Default AUS, damit die normale Anzeige nicht ungefragt
        // durcheinandergewirbelt wird. Gedacht fuer Demo-/Vorstellungs-
        // Instanzen (Kiosk-artige Slideshow), bewusst NICHT konfigurierbares
        // Intervall - 10s war Dietmars konkreter Wunsch, kein generisches
        // Feature mit Einstellmoeglichkeit.
        $this->RegisterPropertyBoolean('AutoCycleTabs', false);
        // Szenario-Vergleich (17.09.2026, EMS_SimulateDayPlanScenarios(),
        // per send_message abgestimmt) - ABSICHTLICH NICHT in form.json:
        // Dietmars Vorgabe ist, dass andere Nutzer diese Entwickler-Ansicht
        // (hypothetische EEG-Rechtslagen ueber verschiedene IBN-Daten) gar
        // nicht erst zu sehen bekommen, auch nicht als abschaltbare Option.
        // Nur per direktem IPS_SetProperty()/eval aktivierbar. Der
        // zugehoerige "Szenarien"-Reiter bleibt ohne diese Property
        // unsichtbar (hasScenarios in buildPayload() bleibt false) - kein
        // Hinweis im UI, dass es ihn ueberhaupt gibt.
        $this->RegisterPropertyBoolean('DevScenarioCompare', false);

        // Tagesbilanz mit Herkunftstrennung (31.10.2026): je abgeschlossenem Tag die aufgeteilten Summen und der Batterie-Mischzustand am
        // Tagesende, Format {"2026-10-30": {"t": {...}, "E": kWh, "s": PV-Anteil 0..1}}. Nur Cache, jederzeit neu berechenbar.
        $this->RegisterAttributeString('BalanceDayCache', '{}');
        // zuletzt aus Ladestand und Energiefluss geschaetzte Batteriekapazitaet (kWh), falls der InverterHub keine liefert
        $this->RegisterAttributeString('BalanceCapKwh', '0');
        $this->RegisterAttributeString('ReviewHintDismissed', '0');
        $this->RegisterAttributeString('SeenNews', '');
        // "Wozu dieses Modul?" (SUITE.md "Einheitliche Formular-Optik" Punkt 0,
        // 14.09.2026) - einmalig dismissible, nicht versioniert.
        $this->RegisterAttributeBoolean('PurposeIntroGone', false);
        // Jahresvergleich-Konfiguration (Dietmar, 31.07.2026): spezifischer
        // erwarteter Jahresertrag + Anlagenleistung (auto aus Prognose ODER
        // manuell) + 12 Monatsanteile in % - siehe YearCompareConfig().
        $this->RegisterAttributeString('YearCompareConfig', '{}');
        // 15-Minuten-Cache der PV-Prognose fuer die Sonnen-Tattoos
        // (PvfSunForecast()).
        $this->RegisterAttributeString('AmpelHistory', '');
        $this->RegisterAttributeInteger('AmpelBackfillAt', 0);
        $this->RegisterAttributeString('PvfSunCache', '');
        // Manuell nachgetragene Vorjahreswerte (Dietmar, 05.08.2026): Monate
        // vor Inbetriebnahme des Archivs/der Anlage haben keine Zaehler-
        // historie - hier lassen sich pro Jahr/Monat feste kWh-Werte
        // eintragen, die BuildYearCompare() nur dort einsetzt, wo das
        // Archiv selbst keinen Wert liefert (echte Messwerte haben immer
        // Vorrang). Format: {"2025": {"1": 436.0, "2": 464.94, ...}}.
        $this->RegisterAttributeString('ManualHistory', '{}');
        // Einfuehrungs-Tour bei erster Benutzung (29.08.2026, Dietmar:
        // "eine Tour die bei der ersten Benutzung eingeblendet und nur per
        // Haken ausgeblendet werden kann") - je Instanz einmalig, WebFront-
        // seitig. Bestaetigung kommt ueber den WebHook zurueck
        // (ProcessHookData(), ?dismissTour=1) - die Kachel selbst hat als
        // sandboxed HTML-SDK-Tile keinen anderen Rueckkanal in die Instanz.
        $this->RegisterAttributeBoolean('TourSeen', false);

        // Animationsstil der einklappbaren Reiterleiste, waehlbar hinter
        // dem Doppelpfeil (Dietmar, 27.08.2026: "Mache doch alle 4 und
        // baue die Auswahl hinter den Doppelpfeil") - echte Instanz-
        // Variable mit EnableAction statt Formular-Property (SUITE.md
        // Punkt 10, Muster HeatSchema/Forecast). Default nur bei ECHTER
        // Neuanlage setzen: Create() laeuft bei jedem Symcon-Neustart
        // erneut, ein unbedingtes SetValue() wuerde die Wahl sonst bei
        // jedem Neustart zuruecksetzen (CometWiFi-Fund, 16.08.2026).
        if (!IPS_VariableProfileExists('NRGDASHMON.TabAnim')) {
            IPS_CreateVariableProfile('NRGDASHMON.TabAnim', VARIABLETYPE_INTEGER);
        }
        IPS_SetVariableProfileAssociation('NRGDASHMON.TabAnim', 0, NRGDASH_Text::t('Springy slide-in'), '', -1);
        IPS_SetVariableProfileAssociation('NRGDASHMON.TabAnim', 1, NRGDASH_Text::t('3D cascade flip'), '', -1);
        IPS_SetVariableProfileAssociation('NRGDASHMON.TabAnim', 2, NRGDASH_Text::t('Corner by corner into the arrow'), '', -1);
        IPS_SetVariableProfileAssociation('NRGDASHMON.TabAnim', 3, NRGDASH_Text::t('Blur morph'), '', -1);
        $animIsNew = @IPS_GetObjectIDByIdent('TabAnimation', $this->InstanceID) === false;
        $this->RegisterVariableInteger('TabAnimation', NRGDASH_Text::t('Tab bar animation'), 'NRGDASHMON.TabAnim', 10);
        $this->EnableAction('TabAnimation');
        if ($animIsNew) {
            $this->SetValue('TabAnimation', 0);
        }

        $this->RegisterTimer('Refresh', 0, 'NRGDASHPVMON_Render($_IPS[\'TARGET\']);');
        $this->RegisterTimer('BalanceBackfill', 0, 'NRGDASHPVMON_BalanceBackfill($_IPS[\'TARGET\']);');
        $this->SetVisualizationType(1);
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        // Gemeinsame Texte aus libs/FormLayout.php und libs/FormStatus.php (NRGDASH_Text): Uebersetzer eintragen, bis das Modul selbst umgestellt ist
        NRGDASH_Text::setzen(fn (string $text): string => $this->Translate($text));
        $this->SetVisualizationType(1);
        $this->SetStatus(102);
        // Archivbasierte Kachel (kein VM_UPDATE-Ereignis wie beim Energiefluss-
        // Diagramm) - periodischer Timer statt Ereignissteuerung, plus ein
        // sofortiger Lauf bei ApplyChanges() (Kernel-Start/Formular-Übernehmen),
        // damit eine offene Kachel nicht bis zum ersten Timer-Tick auf einem
        // veralteten Stand bleibt (siehe NRGDashboardTile, gleiche Lehre).
        $this->SetTimerInterval('Refresh', 5 * 60 * 1000);
        $this->SetTimerInterval('BalanceBackfill', 2 * 60 * 1000);
        // Standalone-Webseite fuer IPSView/Browser (WebView/Popup) - Muster
        // Prognoses Energiebilanz-Modul (Dietmar, 27.08.2026: "alle Kacheln
        // ... auch so vorbereiten, dass man sie in IPSView einbinden kann").
        if (IPS_GetKernelRunlevel() === KR_READY) {
            $this->SyncHook('/hook/nrgdashpvmonitor' . $this->InstanceID);
        } else {
            $this->RegisterMessage(0, IPS_KERNELMESSAGE);
        }
        // Nach Konfigurationsaenderung/Start immer der volle Satz
        $this->pvPush(true);
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        if ($Message === IPS_KERNELMESSAGE && isset($Data[0]) && $Data[0] === KR_READY) {
            $this->ApplyChanges();
        }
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
        // Diagnose Reiter-Sprung (0.18.2): Angaben der Seite selbst (Kennung je Seitenaufbau, Alter, Reiter, Ausloeser)
        $diag = '';
        foreach (['diag', 'pid', 'age', 'tab', 'from', 'why', 'ems', 'vis'] as $k) {
            if (isset($_GET[$k])) {
                $diag .= ' ' . $k . '=' . substr((string) preg_replace('/[^A-Za-z0-9_.:-]/', '', (string) $_GET[$k]), 0, 24);
            }
        }
        if (isset($_GET['diag'])) {
            $art = 'Diag';
        }
        $this->SendDebug('Hook', sprintf('%s seq=%s%s von %s UA=%s', $art, (string) ($_GET['seq'] ?? '-'), $diag, (string) ($_SERVER['REMOTE_ADDR'] ?? '?'), $ua), 0);
    }

    /**
     * Liefert die Kachel als eigenstaendige Webseite (fuer IPSView-WebView/
     * Popup oder jeden Browser). Aufruf: /hook/nrgdashpvmonitor<InstanzID>.
     * Mit ?json=1 werden nur die Daten geliefert (fuer die Auto-Aktualisierung).
     */
    public function ProcessHookData()
    {
        $this->hookDebug();
        // nie aus einem Zwischenspeicher: sonst koennte eine WebView die Seite neu aufbauen, ohne dass der Server es sieht
        header('Cache-Control: no-store');
        if (isset($_GET['diag'])) {
            header('Content-Type: application/json; charset=utf-8');
            echo '{}';
            return;
        }
        // Einfuehrungs-Tour bestaetigt (29.08.2026) - vom Tour-Overlay in
        // module.html per fetch() aufgerufen, siehe Create()/dismissTour().
        if (isset($_GET['dismissTour']) && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $this->WriteAttributeBoolean('TourSeen', true);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true]);
            return;
        }
        // Nachforderungen der eigenstaendigen Webseite (IPSView/Browser): dort gibt es
        // kein requestAction() des Symcon-Rahmens, Bilanz/Jahresvergleich/Tagesplan/
        // weitere Tage blieben bei "Lade ..." stehen (Fund somm, 20.09.2026). Nur lesende
        // Nachforderungen - schreibende Aktionen (Nachtragen, Konfiguration) gehen
        // bewusst NICHT ueber den offenen WebHook.
        if (isset($_GET['action'])) {
            header('Content-Type: application/json; charset=utf-8');
            $allowed = ['dayData', 'dayPlanLoad', 'dayPlanHistory', 'flowPeriod', 'balancePeriod', 'yearCompare', 'stromgedachtLoad', 'reviewLoad'];
            $ident = (string) $_GET['action'];
            if (!in_array($ident, $allowed, true)) {
                echo json_encode([]);
                return;
            }
            $this->hookCapture = [];
            $this->RequestAction($ident, (string) ($_GET['value'] ?? '{}'));
            $out = $this->hookCapture;
            $this->hookCapture = null;
            echo '[' . implode(',', $out) . ']';
            return;
        }
        if (isset($_GET['json'])) {
            header('Content-Type: application/json; charset=utf-8');
            // Mit ?seq=<letzte Nummer>: nichts, wenn sich nichts getan hat, sonst das Delta oder der zuletzt gesendete volle
            // Satz (aus dem Buffer, ohne neue Archivabfragen). Ohne seq wie bisher ein frisch gebautes Paket.
            $cur = (int) $this->GetBuffer('PvSeq');
            if (isset($_GET['seq']) && $cur > 0) {
                $cs = (int) $_GET['seq'];
                if ($cs === $cur) {
                    echo json_encode(['ok' => true, 'type' => 'tick']);
                    return;
                }
                $dj = (string) $this->GetBuffer('PvDeltaJson');
                if ($dj !== '' && $cs === $cur - 1) {
                    echo $dj;
                    return;
                }
                $base = $this->pvBaseLoad();
                if (is_array($base)) {
                    $base['seq'] = $cur;
                    echo json_encode($base);
                    return;
                }
            }
            $p = $this->buildPayload();
            $p['seq'] = $cur;
            echo json_encode($p);
            return;
        }
        header('Content-Type: text/html; charset=utf-8');
        $html = NRGDASH_Text::kachelHtml((string) file_get_contents(__DIR__ . '/module.html'), self::TILE_TEXTS);
        $html = str_replace('/*__ECHARTS_JS__*/', '', $html);
        $html = str_replace('/*__REVIEW_JS__*/', (string) file_get_contents(__DIR__ . '/review.js'), $html);
        $html .= '<script>window.NRGDASH_STANDALONE=true;function requestAction(ident,value){fetch(window.location.pathname+"?action="+encodeURIComponent(ident)'
               . '+"&value="+encodeURIComponent(value||"{}")).then(function(r){return r.json();})'
               . '.then(function(l){l.forEach(function(m){handleMessage(m);});}).catch(function(){});}</script>';
        $first = $this->buildPayload();
        $first['seq'] = (int) $this->GetBuffer('PvSeq');
        $html .= '<script>handleMessage(' . json_encode($first) . ');'
               . 'nrgDiag("start");'
               . 'window.addEventListener("pageshow",function(e){if(e.persisted){nrgDiag("cache");}});'
               // unsichtbare Seiten (IPSView legt beim Neuoeffnen eine weitere WebView an, die alte laeuft weiter) rufen nichts ab
               . 'function nrgPoll(){if(document.visibilityState==="hidden"){return;}fetch(window.location.pathname+"?json=1&seq="+lastSeq+nrgDiagArgs())'
               . '.then(function(r){return r.text();}).then(function(t){handleMessage(t);})'
               . '.catch(function(){});}'
               . 'document.addEventListener("visibilitychange",function(){nrgDiag("sicht");nrgPoll();});'
               . 'setInterval(nrgPoll,30000);</script>';
        echo $html;
    }

    /** Eine Variable-Quelle: eigene Angabe ✏️, automatisch 🔗 (Feld ausgeblendet), sonst ℹ️ mit Folge. */
    private function varSourceLine(array &$elements, string $field, string $label, int $resolved, string $noneText): string
    {
        $line = $this->autoFieldLine($elements, $field, $label, $this->readIntProperty($field, 0) === $resolved ? $resolved : 0, $resolved, 'InverterHub', $noneText, false);
        $aid = $this->ArchiveID();
        if ($resolved > 0 && $aid > 0 && !@AC_GetLoggingStatus($aid, $resolved)) {
            $line .= ' ' . NRGDASH_Text::t('⚠️ not logged in the archive - history and year comparison stay empty.');
        }
        return $line;
    }

    /** MPPT-Straenge: was die Automatik gefunden hat, sonst die manuellen Felder (die gelten nur ohne Fund). */
    private function mpptSourceLine(): string
    {
        $auto = $this->MpptAutoPowerIDs();
        $ids = count($auto) > 0 ? $auto : $this->MpptManualPowerIDs();
        $names = [];
        foreach ($ids as $vid) {
            $names[] = IPS_GetName($vid) . ' (#' . $vid . ')';
        }
        if (count($auto) > 0) {
            return NRGDASH_Text::t('🔗 MPPT strings: %s (detected automatically) - the MPPT fields below are not needed.', implode(', ', $names));
        }
        if (count($ids) > 0) {
            return NRGDASH_Text::t('✏️ MPPT strings: %s (chosen below).', implode(', ', $names));
        }
        return NRGDASH_Text::t('ℹ️ MPPT strings: not found - no MPPT view (check the PV string group in InverterHub or choose the variables below).');
    }

    /** Verbindungsstatus aller Datenquellen (SUITE.md "Verbund-Verbindungen sichtbar machen" + "Wert kommt automatisch"). */
    private function sourcesStatusLines(array &$elements): string
    {
        $ihubCount = count((array) @IPS_GetInstanceListByModuleID('{BBE2C593-1A91-426D-A714-29A9C7E87589}'));
        $lines = [];
        if ($this->readIntProperty('PvPowerID', 0) <= 0 && $ihubCount > 1 && $this->PvPowerID() <= 0) {
            $lines[] = NRGDASH_Text::t('⚠️ %d InverterHub instances found, but no unambiguous PV power - choose PV power, battery and grid explicitly below (nothing is guessed).', $ihubCount);
        }
        $lines[] = $this->varSourceLine($elements, 'PvPowerID', NRGDASH_Text::t('PV power'), $this->PvPowerID(), NRGDASH_Text::t('needed - the PV tab, daily plan actuals and year comparison stay without data (choose below or install InverterHub).'));
        $lines[] = $this->varSourceLine($elements, 'BatPowerID', NRGDASH_Text::t('Battery power'), $this->BatPowerID(), NRGDASH_Text::t('not found - the battery tab is missing.'));
        $lines[] = $this->varSourceLine($elements, 'SocID', NRGDASH_Text::t('Battery state of charge'), $this->SocID(), NRGDASH_Text::t('not found - no SOC history.'));
        $lines[] = $this->varSourceLine($elements, 'GridPowerID', NRGDASH_Text::t('Grid power'), $this->GridPowerID(), NRGDASH_Text::t('not found - no grid import bar in the electricity price tab.'));
        $lines[] = $this->mpptSourceLine();
        $ems = $this->EmsInstanceID();
        $lines[] = $ems > 0
            ? NRGDASH_Text::t('🔗 EMS: %s (detected automatically, %s) - daily plan, scenarios.', $this->formInstanceLabel($ems), $this->formInstanceState($ems))
            : NRGDASH_Text::t('ℹ️ EMS: not found - the daily plan tab stays hidden.');
        $pvf = $this->PvfInstanceID();
        $lines[] = $this->autoFieldLine($elements, 'PvfInstance', NRGDASH_Text::t('PV forecast'), $this->readIntProperty('PvfInstance', 0) === $pvf ? $pvf : 0, $pvf, NRGDASH_Text::t('the instance search'), NRGDASH_Text::t('not found - no expected values in the solar tab and year comparison.'));
        $tib = $this->TibberInstanceID();
        $spot = $this->SpotInstanceID();
        $lines[] = $tib > 0
            ? $this->autoFieldLine($elements, 'TibberInstance', NRGDASH_Text::t('Price curve Tibber'), $this->readIntProperty('TibberInstance', 0) === $tib ? $tib : 0, $tib, NRGDASH_Text::t('the instance search'), '')
            : NRGDASH_Text::t('ℹ️ Price curve Tibber: not found.');
        if ($spot > 0) {
            $lines[] = NRGDASH_Text::t('🔗 Spot price curve: %s (detected automatically).', $this->formInstanceLabel($spot));
        } elseif ($tib > 0) {
            $lines[] = NRGDASH_Text::t('ℹ️ Spot price curve: not found.');
        } else {
            $lines[] = NRGDASH_Text::t('ℹ️ Spot price curve: not found - the electricity price tab only shows grid import.');
        }
        return implode("\n", $lines);
    }

    public function GetConfigurationForm()
    {
        $form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        if (!isset($form['elements']) || !is_array($form['elements'])) {
            $form['elements'] = [];
        }

        // Das Label mit dem Hook-Pfad enthält einen eingesetzten Wert: die Konsole fände den Text so nicht mehr, deshalb selbst übersetzen.
        $this->setFormCaption($form['elements'], 'HookInfo', NRGDASH_Text::t('IPSView/popup: the tile also runs as a standalone web page at http://<Symcon-IP>:3777%s (auto-refresh every 30 s). In IPSView, place a WebView element on a popup page and enter this URL. Note: WebHooks can be reached on the local network without logging in.', '/hook/nrgdashpvmonitor' . $this->InstanceID));
        $this->injectVersionIntoDocPanel($form);
        $this->setFormStatusLine($form['elements'], 'SourcesStatus', $this->sourcesStatusLines($form['elements']));

        $banner = $this->newsBanner();
        if ($banner !== null) {
            array_unshift($form['elements'], $banner);
        }
        $purposeIntro = $this->PurposeIntro();
        if ($purposeIntro !== null) {
            array_unshift($form['elements'], $purposeIntro);
        }

        if (!@$this->ReadAttributeBoolean('ReviewHintDismissed')) {
            $form['elements'][] = [
                'type' => 'ExpansionPanel', 'name' => 'ReviewHint', 'expanded' => true,
                'caption' => '💬  Feedback in the Symcon forum',
                'items' => [
                    ['type' => 'Label', 'caption' => 'NRGDashboard is in beta — feedback, bug reports and wishes are explicitly welcome in the forum thread.'],
                    ['type' => 'Button', 'caption' => 'To the forum thread', 'onClick' => "echo '" . self::FORUM_URL . "';", 'link' => true],
                    ['type' => 'Button', 'caption' => 'Got it – do not show again', 'onClick' => 'NRGDASHPVMON_DismissReviewHint($id);'],
                ],
            ];
        }
        $form['elements'][] = $this->LicenseHint();

        return json_encode($form);
    }

    private function injectVersionIntoDocPanel(array &$form): void
    {
        $lib = @IPS_GetLibrary('{8D4E7A2C-1F6B-4C93-A5D8-3E9F1B6C7D02}');
        $verTxt = (is_array($lib) && isset($lib['Version']))
            ? NRGDASH_Text::t('ℹ️ NRG-Stack Dashboard version %s (build %s)', $lib['Version'], $lib['Build'] ?? '?')
            : 'ℹ️ NRG-Stack Dashboard';
        foreach ($form['elements'] as &$el) {
            if (($el['type'] ?? '') === 'ExpansionPanel' && ($el['name'] ?? '') === 'PanelDoc') {
                array_unshift($el['items'], ['type' => 'Label', 'caption' => $verTxt]);
                return;
            }
        }
        unset($el);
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
                ['type' => 'Label', 'caption' => 'Detailed history view for PV, battery, grid, wallbox and further tabs - including spot price overlay and year comparison.'],
                ['type' => 'Label', 'caption' => 'The benefit: dive deep into your own generation/consumption data without building charts of your own - tabs without a suitable data source hide themselves automatically.'],
                ['type' => 'Label', 'caption' => NRGDASH_Text::t('The devices come automatically from InverterHub/MeterHub, the spot price optionally from the “%s” module or Tibber. NRGDashboardTile additionally shows the complete energy flow as a single tile.', $this->spotModuleName())],
                ['type' => 'Button', 'caption' => 'Got it – do not show again', 'onClick' => 'NRGDASHPVMON_AckPurposeIntro($id);'],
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
        $items = [['type' => 'Label', 'caption' => NRGDASH_Text::t('🆕 New since the version you last saw — please take a quick look and check your settings if needed:')]];
        $multi = count($pending) > 1;
        foreach ($pending as $ver => $lines) {
            if ($multi) {
                $items[] = ['type' => 'Label', 'caption' => NRGDASH_Text::t('Version %s:', $ver)];
            }
            foreach ($lines as $line) {
                $items[] = ['type' => 'Label', 'caption' => '• ' . NRGDASH_Text::t($line)];
            }
        }
        $items[] = ['type' => 'Button', 'caption' => 'Got it – do not show again', 'onClick' => 'NRGDASHPVMON_AckNews($id);'];
        $latest = array_key_last($pending);
        return ['type' => 'ExpansionPanel', 'name' => 'NewsPanel', 'caption' => NRGDASH_Text::t('🆕 New up to version %s', $latest), 'expanded' => true, 'items' => $items];
    }

    // Eigene Modul-GUID (14.09.2026, "geteiltes Ausblenden ueber
    // Geschwister-Instanzen") - fuer die Geschwistersuche unten, NICHT
    // fuer die Discovery anderer Verbund-Module (dafuer stehen eigene
    // GUID-Konstanten je Partnermodul).
    private const SELF_MODULE_GUID = '{E1A674D1-F48F-492D-B172-F8B9390BFEB3}';

    /** "Uebernehmen": siehe AckNewsApply() - nur lokaler Zustand, keine Propagation. */
    public function DismissReviewHintApply(): void
    {
        $this->WriteAttributeString('ReviewHintDismissed', '1');
    }

    /** Konsolen-Gegenstueck zur WebFront-Dismiss-Tour. */
    public function ResetTour(): string
    {
        $this->WriteAttributeBoolean('TourSeen', false);
        // Store-Checkliste Punkt 13 (13.09.2026): der Button gab bisher keine
        // sichtbare Rueckmeldung in der Konsole - die Wirkung zeigte sich nur
        // beim naechsten Oeffnen der WebFront-Kachel.
        return NRGDASH_Text::t('✅ The tour will be shown again the next time the tile is opened.');
    }

    private function readIntProperty(string $name, int $default): int
    {
        $v = @$this->ReadPropertyInteger($name);
        return is_int($v) ? $v : $default;
    }

    /**
     * Rekursive Ident-Suche unterhalb einer Instanz - IPS_GetObjectIDByIdent
     * findet nur DIREKTE Kinder. InverterHubs Treiber verschiebt seine
     * Variablen aber sofort nach der Anlage in fachliche Unterkategorien
     * (hier z.B. "PV / MPPT") - live bestaetigt (29.07.2026): mppt1_power
     * usw. liegen NICHT direkt an der Instanz, sondern in dieser
     * Unterkategorie. Ohne Rekursion faende IPS_GetObjectIDByIdent sie nie.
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

    private function readStringProperty(string $name, string $default): string
    {
        $v = @$this->ReadPropertyString($name);
        return is_string($v) && $v !== '' ? $v : $default;
    }

    private function readFloatProperty(string $name, float $default): float
    {
        $v = @$this->ReadPropertyFloat($name);
        return is_float($v) ? $v : $default;
    }

    /**
     * Temperaturkorrektur fuer "PV erwartet" - fehlte bisher komplett
     * (Fund der Prognose-Sitzung, 28.07.2026, gegen Dietmars Live-Archiv
     * verifiziert: ohne dieses Glied weicht die Linie ab Mittag zunehmend
     * nach oben ab). Exakt dieselbe NOCT-Naeherung wie in
     * PVPrognose/module.php::fetchOpenMeteo() (Zeilen ~742-748) - selbe
     * Konstanten (800 W/m^2 NOCT-Referenz, 20 K NOCT-Delta), damit unsere
     * Diagnose und die Prognose physikalisch konsistent bleiben, obwohl
     * wir bewusst NICHT PVF_GetForecast() konsumieren (siehe Kommentar bei
     * PvfModel() - ein Wetterprognosefehler soll nicht wie ein
     * Anlagenfehler aussehen; die Temperaturkorrektur hier nutzt dagegen
     * ausschliesslich echte Messwerte, kein API-Aufruf).
     */
    private function DerateFactor(float $ta, float $irrWm2, float $tc): float
    {
        if ($tc == 0.0 || $irrWm2 <= 0.0) {
            return 1.0;
        }
        $tcell = $ta + $irrWm2 / 800.0 * 20.0;
        return max(0.0, 1.0 + ($tc / 100.0) * ($tcell - 25.0));
    }

    /**
     * Einfallswinkel-Korrektur (IAM, "Incidence Angle Modifier") fuer "PV
     * erwartet" (23.09.2026, Dietmar: "PV erwartet weicht im Winter immer
     * staerker ab ... aber ich moechte etwas physikalisch Begruendetes, kein
     * Nachjustieren an den Ist-Wert"). Reiner Geometrie-/Optik-Effekt, gilt
     * fuer JEDE Anlage gleich, keine gelernte/anlagenspezifische Konstante:
     * bei schraegem Lichteinfall (tiefer Sonnenstand, typisch im Winter)
     * reflektiert die Modul-Glasoberflaeche einen groesseren Anteil des
     * Lichts, als eine einfache "Einstrahlung x kWp x PR"-Rechnung erfasst -
     * das bisherige Modell nahm implizit senkrechten Einfall an. Standard-
     * ASHRAE-Naeherung (b0=0.05, Duffie/Beckman "Solar Engineering of
     * Thermal Processes"), verbreitet u.a. in PVsyst/PVWatts. Braucht
     * Sonnenstand (SolarPosition()) UND Modul-Neigung/-Ausrichtung
     * (PVF_GetGenerators() liefert beides bereits fuer PVPrognose, siehe
     * PvfModel()) - fehlen Neigung/Ausrichtung eines Generators, bleibt der
     * Faktor 1.0 (unveraendertes bisheriges Verhalten, kein Rueckschritt).
     */
    private function IncidenceAngleFactor(float $sunElevDeg, float $sunAzDeg, float $tiltDeg, float $panelAzDeg): float
    {
        if ($sunElevDeg <= 0.0) {
            return 0.0;
        }
        $rad = M_PI / 180.0;
        $cosAoi = sin($sunElevDeg * $rad) * cos($tiltDeg * $rad)
            + cos($sunElevDeg * $rad) * sin($tiltDeg * $rad) * cos(($sunAzDeg - $panelAzDeg) * $rad);
        if ($cosAoi <= 0.01) {
            // Sonne kommt von hinter der Modulebene - keine direkte
            // Einstrahlung auf die Vorderseite moeglich.
            return 0.0;
        }
        $b0 = 0.05;
        return max(0.0, min(1.0, 1.0 - $b0 * (1.0 / $cosAoi - 1.0)));
    }

    /**
     * Summe der Generator-kWp, je Generator mit seinem Einfallswinkel-Faktor
     * zum Zeitpunkt $ts gewichtet (23.09.2026) - ersetzt $model['totalKwp']
     * an den Stellen, wo die Erwartungskurve tatsaechlich pro Zeitpunkt
     * berechnet wird. Ohne Standort ($coords===null) oder ohne
     * Neigung/Ausrichtung eines Generators zaehlt dieser mit Faktor 1.0
     * (unveraendertes bisheriges Verhalten) - kein erfundener Standardwert.
     */
    /**
     * Summe (Modul-Einstrahlung x kWp) je Generator - ersetzt die fruehere
     * IamWeightedKwp() (23.09.2026, Dietmar-Fund: "Der Einstrahlsensor kommt
     * von einer Ecowitt Wetterstation und ist horizontal ausgerichtet").
     * Ein horizontaler Sensor misst GRUNDSAETZLICH weniger als eine geneigte
     * Suedflaeche bei mittlerem Sonnenstand tatsaechlich abbekommt - das war
     * die eigentliche, groessere Fehlerquelle (nicht der Einfallswinkel-
     * Verlust der Modul-Glasoberflaeche allein, siehe IncidenceAngleFactor()
     * weiter unten, das bleibt zusaetzlich bestehen). GhiToPoa() transponiert
     * die horizontale Messung per Erbs-Dekomposition + isotropem Himmels-
     * modell auf die tatsaechliche Modulebene - Standardverfahren der PV-
     * Ertragsmodellierung (z.B. auch in pvlib), rein geometrisch, keine
     * anlagenspezifische Konstante, funktioniert also bei jedem Nutzer. Bei
     * IrradianceHorizontal=false (Sensor bereits in Modulebene montiert)
     * bleibt nur die reine Einfallswinkel-Reflexionskorrektur wie zuvor.
     */
    private function ExpectedIrradianceWeightedKwp(array $model, ?array $coords, int $ts, float $ghi, bool $horizontal): float
    {
        $geometry = $model['generatorGeometry'] ?? [];
        $kwpList = $model['generatorKwp'] ?? [];
        if ($coords === null || count($geometry) !== count($kwpList) || count($kwpList) === 0) {
            return $ghi * (float) ($model['totalKwp'] ?? 0.0);
        }
        $sun = $this->SolarPosition($coords['lat'], $coords['lon'], $ts);
        $sum = 0.0;
        foreach ($kwpList as $i => $kwp) {
            $tilt = $geometry[$i]['tilt'] ?? null;
            $azSouthBased = $geometry[$i]['az'] ?? null;
            if ($tilt === null || $azSouthBased === null) {
                $sum += $kwp * $ghi;
                continue;
            }
            // Konvention-Umrechnung (23.09.2026, live gegen Dietmars Anlage
            // gefunden): PVF_GetGenerators() liefert 'azimuth' in der Open-
            // Meteo-API-Konvention (0=Sued, -90=Ost, +90=West - siehe
            // PVPrognose::fetchOpenMeteo()), SolarPosition() hier rechnet
            // dagegen NORD-basiert (0-360, 180=Sued, wie in der Astronomie/
            // NOAA-Formel ueblich) - ohne diese Umrechnung waere jede
            // Korrektur um 180 Grad verdreht.
            $azNorthBased = fmod(180.0 + $azSouthBased + 360.0, 360.0);
            $poa = $horizontal
                ? $this->GhiToPoa($ghi, $sun['elevation'], $sun['azimuth'], $tilt, $azNorthBased, $ts)
                : $ghi * $this->IncidenceAngleFactor($sun['elevation'], $sun['azimuth'], $tilt, $azNorthBased);
            $sum += $kwp * $poa;
        }
        return $sum;
    }

    /**
     * Horizontale Einstrahlung (GHI) auf die tatsaechliche Modulebene (POA)
     * umgerechnet (23.09.2026) - Standardverfahren: Erbs-Korrelation zerlegt
     * GHI anhand des Klarheitsindex (Verhaeltnis zur extraterrestrischen
     * Einstrahlung) in Direkt-/Diffusanteil, danach getrennte Transposition
     * (Direktstrahl geometrisch per Einfallswinkel inkl. Glas-Reflexions-
     * verlust, Diffusstrahlung ueber das isotrope Himmelsmodell nach Liu &
     * Jordan, Bodenreflexion mit Standard-Albedo 0,2 fuer Gras/uebliches
     * Gelaende). Rein geometrisch/physikalisch, keine gelernte Konstante.
     */
    private function GhiToPoa(float $ghi, float $sunElevDeg, float $sunAzDeg, float $tiltDeg, float $panelAzDeg, int $ts): float
    {
        if ($ghi <= 0.0 || $sunElevDeg <= 0.0) {
            return 0.0;
        }
        $rad = M_PI / 180.0;
        $cosZenith = cos((90.0 - $sunElevDeg) * $rad);
        if ($cosZenith <= 0.01) {
            return 0.0;
        }
        $dayOfYear = (int) gmdate('z', $ts) + 1;
        $eccCorr = 1.0 + 0.033 * cos(2 * M_PI * $dayOfYear / 365.0);
        $ghi0 = 1361.0 * $eccCorr * $cosZenith; // extraterrestrische Horizontal-Einstrahlung
        if ($ghi0 <= 1.0) {
            return 0.0;
        }
        $kt = max(0.0, min(1.0, $ghi / $ghi0)); // Klarheitsindex
        if ($kt <= 0.22) {
            $kd = 1.0 - 0.09 * $kt;
        } elseif ($kt <= 0.80) {
            $kd = 0.9511 - 0.1604 * $kt + 4.388 * $kt ** 2 - 16.638 * $kt ** 3 + 12.336 * $kt ** 4;
        } else {
            $kd = 0.165;
        }
        $kd = max(0.0, min(1.0, $kd));
        $dhi = $kd * $ghi;   // diffuse Horizontal-Einstrahlung
        $bhi = $ghi - $dhi;  // direkte Horizontal-Einstrahlung
        $dni = $bhi / $cosZenith; // Direktnormalstrahlung

        $cosAoi = sin($sunElevDeg * $rad) * cos($tiltDeg * $rad)
            + cos($sunElevDeg * $rad) * sin($tiltDeg * $rad) * cos(($sunAzDeg - $panelAzDeg) * $rad);
        $iam = ($cosAoi > 0.0) ? $this->IncidenceAngleFactor($sunElevDeg, $sunAzDeg, $tiltDeg, $panelAzDeg) : 0.0;
        $poaBeam = ($cosAoi > 0.0) ? $dni * $cosAoi * $iam : 0.0;
        $poaDiffuse = $dhi * (1.0 + cos($tiltDeg * $rad)) / 2.0;
        $albedo = 0.2;
        $poaGround = $ghi * $albedo * (1.0 - cos($tiltDeg * $rad)) / 2.0;
        return max(0.0, $poaBeam + $poaDiffuse + $poaGround);
    }

    /**
     * Sonnenhoehe/-azimut fuer einen Zeitpunkt (23.09.2026, fuer
     * IncidenceAngleFactor()) - date_sun_info() (bereits genutzt in
     * SunRange()) liefert nur Auf-/Untergang eines TAGES, keine
     * Momentanposition. Vereinfachter NOAA-Algorithmus (Solar Position
     * Calculator, https://gml.noaa.gov/grad/solcalc/solareqns.PDF) -
     * hinreichend genau (< 0.5 Grad) fuer eine Verlust-Korrektur, keine
     * Praezisions-Astronomie. $ts ist ein Unix-Zeitstempel (UTC), deshalb
     * ausschliesslich gmdate() darin - jede lokale Zeitzone wuerde die
     * Ortszeit-Korrektur (4*lon Minuten) verfaelschen.
     */
    private function SolarPosition(float $lat, float $lon, int $ts): array
    {
        $rad = M_PI / 180.0;
        $dayOfYear = (int) gmdate('z', $ts) + 1;
        $hourUtc = (int) gmdate('G', $ts) + ((int) gmdate('i', $ts)) / 60.0 + ((int) gmdate('s', $ts)) / 3600.0;
        $gamma = 2 * M_PI / 365.0 * ($dayOfYear - 1 + ($hourUtc - 12) / 24.0);
        $eqtime = 229.18 * (0.000075 + 0.001868 * cos($gamma) - 0.032077 * sin($gamma)
            - 0.014615 * cos(2 * $gamma) - 0.040849 * sin(2 * $gamma));
        $decl = 0.006918 - 0.399912 * cos($gamma) + 0.070257 * sin($gamma)
            - 0.006758 * cos(2 * $gamma) + 0.000907 * sin(2 * $gamma)
            - 0.002697 * cos(3 * $gamma) + 0.00148 * sin(3 * $gamma);
        $timeOffset = $eqtime + 4 * $lon; // Minuten, UTC-basiert -> keine Zeitzonen-Konstante noetig
        $tst = $hourUtc * 60 + $timeOffset; // wahre Sonnenzeit in Minuten
        $ha = ($tst / 4.0) - 180.0; // Stundenwinkel in Grad
        $haRad = $ha * $rad;
        $latRad = $lat * $rad;
        $elevRad = asin(max(-1.0, min(1.0, sin($latRad) * sin($decl) + cos($latRad) * cos($decl) * cos($haRad))));
        $cosAzNum = sin($decl) - sin($latRad) * sin($elevRad);
        $cosAzDen = cos($latRad) * cos($elevRad);
        $cosAz = ($cosAzDen != 0.0) ? $cosAzNum / $cosAzDen : 0.0;
        $azRad = acos(max(-1.0, min(1.0, $cosAz)));
        $azDeg = ($ha > 0) ? 360.0 - $azRad / $rad : $azRad / $rad;
        return ['elevation' => $elevRad / $rad, 'azimuth' => $azDeg];
    }

    /**
     * Findet die PV-Leistungsvariable automatisch über InverterHub
     * (IHUB_GetFunctions - Objekt-Vertrag, siehe NRGDashboardTile::
     * discoverInverterHub()), falls keine explizit gewählt wurde. Nimmt die
     * erste gefundene InverterHub-Instanz - bei mehreren Instanzen (mehrere
     * Wechselrichter) muss die Variable explizit gewählt werden, es wird
     * NICHT geraten (Muster: PvfInstanceID() bei InverterHub selbst).
     */
    private function PvPowerID(): int
    {
        $explicit = $this->readIntProperty('PvPowerID', 0);
        if ($explicit > 0 && IPS_VariableExists($explicit)) {
            return $explicit;
        }
        if (!function_exists('IHUB_GetFunctions')) {
            return 0;
        }
        $ids = @IPS_GetInstanceListByModuleID('{BBE2C593-1A91-426D-A714-29A9C7E87589}');
        if (!is_array($ids) || count($ids) === 0) {
            return 0;
        }
        // Mehrere Instanzen (z. B. Alt-Instanz neben der aktuellen): zaehlt nur,
        // was tatsaechlich eine existierende PV-Leistungsvariable liefert. Genau
        // EIN solcher Treffer ist eindeutig; bei mehreren wird weiter nicht geraten.
        $found = [];
        foreach ($ids as $iid) {
            $data = @IHUB_GetFunctions((int) $iid);
            $pv = is_array($data) ? (int) ($data['pvPowerID'] ?? 0) : 0;
            if ($pv > 0 && IPS_VariableExists($pv)) {
                $found[$pv] = true;
            }
        }
        return count($found) === 1 ? (int) array_key_first($found) : 0;
    }

    /**
     * Liefert die InverterHub-Instanz, sofern genau eine installiert ist -
     * gemeinsame Grundlage fuer alle IHUB_GetFunctions()-basierten Zugriffe
     * (PV/Batterie/SOC), damit die "kein Raten bei mehreren WR"-Regel an
     * einer Stelle gilt.
     */
    private function singleInverterHubID(): int
    {
        if (!function_exists('IHUB_GetFunctions')) {
            return 0;
        }
        $ids = @IPS_GetInstanceListByModuleID(self::INVERTERHUB_GUID);
        return $this->pickSingleActiveInstance($ids);
    }

    private function BatPowerID(): int
    {
        $explicit = $this->readIntProperty('BatPowerID', 0);
        if ($explicit > 0 && IPS_VariableExists($explicit)) {
            return $explicit;
        }
        $ihub = $this->singleInverterHubID();
        if ($ihub <= 0) {
            return 0;
        }
        $data = @IHUB_GetFunctions($ihub);
        $bat = (int) ($data['batPowerID'] ?? 0);
        return ($bat > 0 && IPS_VariableExists($bat)) ? $bat : 0;
    }

    private function GridPowerID(): int
    {
        $explicit = $this->readIntProperty('GridPowerID', 0);
        if ($explicit > 0 && IPS_VariableExists($explicit)) {
            return $explicit;
        }
        $ihub = $this->singleInverterHubID();
        if ($ihub <= 0) {
            return 0;
        }
        $data = @IHUB_GetFunctions($ihub);
        $grid = (int) ($data['gridPowerID'] ?? 0);
        return ($grid > 0 && IPS_VariableExists($grid)) ? $grid : 0;
    }

    /**
     * Vorzeichen-Multiplikator, um eine Netzleistungs-Variable in unsere
     * kanonische Konvention "+ = Einspeisung" zu lesen - Fund der MeterHub-
     * Sitzung, 23.08.2026: MeterHub zaehlt Netzleistung modulweit als
     * "+ = Bezug" (MeterHub/README.md, Zeile 166; MeterHub/CLAUDE.md,
     * Punkt 2 - GENAU umgekehrt zu unserer eigenen Konvention). Dietmars
     * manueller GridPowerID-Override zeigt auf MeterHubs "power_total"
     * (Inexogy), wurde bisher aber ungeprueft im "+Einspeisung"-Sinn
     * gelesen - Netzbezug und Einspeisung erschienen dadurch im
     * Strompreis-Reiter vertauscht. Statt eines manuellen Vorzeichen-Flags
     * wird die Herkunft automatisch erkannt: entspricht $vid der powerID
     * einer MeterHub-"grid"-Zuordnung (MHUB_GetFunctions()), ist das
     * Vorzeichen -1, sonst (IHUB-Pfad oder eine andere manuelle
     * Verknuepfung) unveraendert +1 - funktioniert unabhaengig davon, ob
     * $vid automatisch oder manuell (Property GridPowerID) verknuepft
     * wurde, ohne dass Dietmar am Formular etwas aendern muss.
     */
    private function GridPowerSign(int $vid): int
    {
        if ($vid <= 0) {
            return 1;
        }
        $sign = 1;
        foreach ($this->MeterHubAssignments() as $a) {
            if (($a['function'] ?? '') === 'grid' && (int) ($a['powerID'] ?? 0) === $vid) {
                $sign = -1;
                break;
            }
        }
        // Manueller Schalter "Netzleistung umkehren" (Formular) - gilt fuer die im Formular gewaehlte bzw. automatisch gefundene Netz-Variable
        if ($this->ReadPropertyBoolean('GridPowerInvert') && $vid === $this->GridPowerID()) {
            $sign = -$sign;
        }
        return $sign;
    }

    /**
     * Unix-Zeitstempel des letzten Lastgang-Datensatzes, fuer den der
     * Netzzaehler ALLE drei Zielvariablen archiviert hat (MeterHub-Feld
     * "archiveWatermarkTs", MHUB_GetFunctions() contractVersion 1.2) - nur
     * bei verzoegert archivierenden Zaehlern gesetzt ("latency"==="delayed",
     * bei Dietmar Inexogy), sonst null (Echtzeit-Zaehler brauchen keine
     * Anzeige, siehe MeterHub-Sitzung 27.08.2026).
     */
    private function GridArchiveWatermarkTs(): ?int
    {
        foreach ($this->MeterHubAssignments() as $a) {
            if (($a['function'] ?? '') !== 'grid' || ($a['latency'] ?? '') !== 'delayed') {
                continue;
            }
            $ts = $a['archiveWatermarkTs'] ?? null;
            return is_numeric($ts) ? (int) $ts : null;
        }
        return null;
    }

    private function SocID(): int
    {
        $explicit = $this->readIntProperty('SocID', 0);
        if ($explicit > 0 && IPS_VariableExists($explicit)) {
            return $explicit;
        }
        $ihub = $this->singleInverterHubID();
        if ($ihub <= 0) {
            return 0;
        }
        $data = @IHUB_GetFunctions($ihub);
        $soc = (int) ($data['socID'] ?? 0);
        return ($soc > 0 && IPS_VariableExists($soc)) ? $soc : 0;
    }

    /**
     * MPPT-Strang-Referenzen ueber den bereits bestehenden Diagnostik-
     * Vertrag IHUBMON_GetDiagnostics() (Eintrag mppt_string_compare,
     * stringPowerIDs) - kein eigener, neuer Vertrag noetig, InverterHub
     * pflegt diese Zuordnung bereits selbst. Nur bei genau einer
     * InverterHubMonitor-Instanz automatisch, sonst leer (kein Raten).
     */
    private function MpptPowerIDs(): array
    {
        $auto = $this->MpptAutoPowerIDs();
        return count($auto) > 0 ? $auto : $this->MpptManualPowerIDs();
    }

    private function MpptAutoPowerIDs(): array
    {
        $out = [];
        if (function_exists('IHUBMON_GetDiagnostics')) {
            $ids = @IPS_GetInstanceListByModuleID(self::IHUBMON_GUID);
            if (is_array($ids) && count($ids) === 1) {
                $data = @IHUBMON_GetDiagnostics((int) $ids[0]);
                if (is_array($data) && isset($data['entries']) && is_array($data['entries'])) {
                    foreach ($data['entries'] as $entry) {
                        if (($entry['type'] ?? '') === 'mppt_string_compare' && isset($entry['stringPowerIDs'])) {
                            foreach ($entry['stringPowerIDs'] as $n => $vid) {
                                if ((int) $vid > 0 && IPS_VariableExists((int) $vid)) {
                                    $out[(string) $n] = (int) $vid;
                                }
                            }
                            break;
                        }
                    }
                }
            }
        }
        if (count($out) > 0) {
            return $out;
        }
        // Direkter Ident-Zugriff auf die InverterHub-KERNINSTANZ (nicht
        // InverterHubMonitor) - deren Treiber legt die MPPT-Straenge als
        // eigene Variablen mppt1_power../mppt4_power an, allerdings NICHT
        // direkt an der Instanz, sondern in einer fachlichen Unterkategorie
        // ("PV / MPPT") - deshalb rekursive Suche (FindVarByIdent), ein
        // einfaches IPS_GetObjectIDByIdent faende nur direkte Kinder (live
        // bestaetigt, 29.07.2026, mit der InverterHub-Sitzung abgestimmt).
        // Dietmar wollte InverterHubMonitor/-Energy NICHT als zusaetzliche,
        // zu unserer Kachel redundante Anzeige-Instanzen behalten - dieser
        // Weg braucht nur die ohnehin vorhandene WR-Instanz, kein
        // Diagnose-Zwischenmodul mehr.
        $ihub = $this->singleInverterHubID();
        if ($ihub > 0) {
            for ($i = 1; $i <= 4; $i++) {
                $vid = $this->FindVarByIdent($ihub, 'mppt' . $i . '_power');
                if ($vid > 0 && IPS_VariableExists($vid)) {
                    $out[(string) $i] = $vid;
                }
            }
            // Vertrag als Rueckfall (InverterHub 1.2, mpptPowerIDs, Index 0 = Strang 1; 18.10.2026 mit der
            // InverterHub-Sitzung: Solis liefert die MPPT-Leistung berechnet, ohne die festen Variablennamen).
            if (count($out) === 0) {
                $data = @IHUB_GetFunctions($ihub);
                if (is_array($data) && !empty($data['mpptPowerIDs']) && is_array($data['mpptPowerIDs'])) {
                    $n = 0;
                    foreach (array_values($data['mpptPowerIDs']) as $vid) {
                        $n++;
                        if ((int) $vid > 0 && IPS_VariableExists((int) $vid)) {
                            $out[(string) $n] = (int) $vid;
                        }
                    }
                }
            }
        }
        return $out;
    }

    private function MpptManualPowerIDs(): array
    {
        // Manueller Rueckfall (Store-Review-Checkliste Punkt 12,
        // "Neuinstallations-Simulation", 28.07.2026): ohne installierte
        // InverterHubMonitor-Instanz gab es bislang KEINEN Weg an MPPT-Daten
        // zu kommen, anders als bei PV/Batterie/SOC, die alle ein manuelles
        // Feld haben - echte Luecke, kein reines Anzeigeproblem.
        $out = [];
        for ($i = 1; $i <= 4; $i++) {
            $vid = $this->readIntProperty('Mppt' . $i . 'ID', 0);
            if ($vid > 0 && IPS_VariableExists($vid)) {
                $out[(string) $i] = $vid;
            }
        }
        return $out;
    }

    private function TibberInstanceID(): int
    {
        $cfg = $this->readIntProperty('TibberInstance', 0);
        if ($cfg > 0 && IPS_InstanceExists($cfg)
            && IPS_GetInstance($cfg)['ModuleInfo']['ModuleID'] === self::TIBBER_GUID) {
            return $cfg;
        }
        $ids = @IPS_GetInstanceListByModuleID(self::TIBBER_GUID);
        return $this->pickSingleActiveInstance($ids);
    }

    /**
     * Aktuelle Strompreiskurve (TIBBERGR_GetPriceCurve, Verbund-Vertrag) -
     * VORWAERTS gerichteter Verlauf (deckt laut Tibber Grid Rewards immer
     * den vollen heutigen Tag von 0 Uhr an ab, plus den Folgetag sobald
     * dessen Preise veroeffentlicht sind - kein reiner "ab jetzt"-Ausschnitt).
     * Fuer Tage VOR heute reicht dieser Vertrag nicht, siehe PriceDaySlots().
     */
    private function PriceCurve(): array
    {
        $id = $this->TibberInstanceID();
        if ($id <= 0 || !function_exists('TIBBERGR_GetPriceCurve')) {
            return [];
        }
        // try/catch (31.08.2026, Anlass: Tibber-eigener Fatal Error in
        // GetPriceApiToken()) - @ unterdrueckt nur Warnings/Notices, keinen
        // Fatal Error/uncaught Throwable AUS der aufgerufenen Funktion
        // selbst. Ohne diesen Schutz reisst ein Absturz bei Tibber unsere
        // gesamte Seite mit, statt dass der Strompreis-Reiter einfach leer
        // bleibt (Muster: runPartnerCall() in NRGDashboardTile).
        try {
            $curve = @TIBBERGR_GetPriceCurve($id);
        } catch (\Throwable $e) {
            return [];
        }
        if (!is_array($curve)) {
            return [];
        }
        $out = [];
        foreach ($curve as $slot) {
            if (!isset($slot['start'], $slot['end'], $slot['price'])) {
                continue;
            }
            $out[] = [(int) $slot['start'] * 1000, (int) $slot['end'] * 1000, (float) $slot['price']];
        }
        return $out;
    }

    private ?array $spotCache = null;

    private function SpotInstanceID(): int
    {
        if (!function_exists('SPOT_GetPriceCurve')) {
            return 0;
        }
        return $this->pickSingleActiveInstance(@IPS_GetInstanceListByModuleID(self::SPOT_GUID));
    }

    /**
     * Börsenpreis-Kurve (SPOT_GetPriceCurve 1.0, 13.09.2026) - Day-Ahead
     * heute/morgen, ct/kWh NETTO (ohne Steuern, Umlagen, Netzentgelt).
     * Verbund-Regel: Spot ist NIE ein Bezugspreis - wird deshalb nur als
     * eigene Kurve und fuer die Markierung negativer Viertelstunden (§ 51
     * EEG) gezeigt, nie in Kosten gerechnet. Slot: [startMs, endMs, ct,
     * aufloesung]. Vergangene Tage: SpotDaySlots() ueber SPOT_GetPriceHistory.
     */
    private function SpotCurve(): array
    {
        if ($this->spotCache !== null) {
            return $this->spotCache;
        }
        $this->spotCache = ['slots' => [], 'quelle' => ''];
        $id = $this->SpotInstanceID();
        if ($id <= 0) {
            return $this->spotCache;
        }
        try {
            $curve = @SPOT_GetPriceCurve($id);
        } catch (\Throwable $e) {
            return $this->spotCache;
        }
        if (is_string($curve)) {
            $curve = json_decode($curve, true);
        }
        if (!is_array($curve)) {
            return $this->spotCache;
        }
        foreach ($curve as $slot) {
            if (!is_array($slot) || !isset($slot['start'], $slot['end'], $slot['price'])) {
                continue;
            }
            $this->spotCache['slots'][] = [(int) $slot['start'] * 1000, (int) $slot['end'] * 1000,
                (float) $slot['price'], (int) ($slot['aufloesung'] ?? 900)];
            if ($this->spotCache['quelle'] === '' && !empty($slot['quelle'])) {
                $this->spotCache['quelle'] = (string) $slot['quelle'];
            }
        }
        return $this->spotCache;
    }

    private function SpotDaySlots(int $dayStart): array
    {
        $dayEnd = strtotime('+1 day', $dayStart);
        // Vergangene Tage: SPOT_GetPriceHistory (Vertrag 1.1, Börsenpreis
        // 0.2.0) aus dem Archiv - erst ab dessen Installation befuellt,
        // Luecken bleiben leer. Aeltere Installationen haben die Funktion nicht.
        if ($dayStart < strtotime('today')) {
            $id = $this->SpotInstanceID();
            if ($id <= 0 || !function_exists('SPOT_GetPriceHistory')) {
                return [];
            }
            try {
                $hist = @SPOT_GetPriceHistory($id, $dayStart, $dayEnd);
            } catch (\Throwable $e) {
                return [];
            }
            if (is_string($hist)) {
                $hist = json_decode($hist, true);
            }
            $out = [];
            foreach ((array) $hist as $slot) {
                if (!is_array($slot) || !isset($slot['start'], $slot['end'], $slot['price'])) {
                    continue;
                }
                $out[] = [(int) $slot['start'] * 1000, (int) $slot['end'] * 1000,
                    (float) $slot['price'], (int) ($slot['aufloesung'] ?? 900)];
            }
            return $out;
        }
        $out = [];
        foreach ($this->SpotCurve()['slots'] as $slot) {
            $s = intdiv($slot[0], 1000);
            if ($s >= $dayStart && $s < $dayEnd) {
                $out[] = $slot;
            }
        }
        return $out;
    }

    /**
     * Strompreis-Stufenverlauf fuer EINEN Kalendertag, als [[startMs, endMs,
     * price],...] - Dietmars Wunsch (28.07.2026): der Strompreis-Reiter soll
     * wie die anderen Reiter Tage rueckwaerts navigieren koennen, nicht nur
     * die aktuelle Vorwaertskurve zeigen.
     *
     * Heute/morgen: aus PriceCurve() (TIBBERGR_GetPriceCurve, deckt den
     * vollen Tag ab) auf das angefragte Fenster zugeschnitten.
     *
     * Tage VOR heute: PriceCurve() kennt sie nicht mehr (reiner Vorwaerts-
     * Vertrag) - stattdessen aus der ARCHIVIERTEN Statusvariable "CurrentPrice"
     * der Tibber Grid Rewards-Instanz rekonstruiert (dort archiviert Tibber
     * Grid Rewards selbst jeden Slot-Wechsel, siehe deren
     * TibberGridReward::ApplyCurrentPriceSlot()). AC_GetLoggedValues liefert
     * die rohen Aenderungszeitpunkte (kein Aggregat) - daraus werden analog
     * priceStepPoints() im Frontend Stufen gebaut: jeder geloggte Wert gilt
     * bis zum naechsten geloggten Zeitpunkt bzw. bis Tagesende. Der Zustand
     * VOR Tagesbeginn (fuer die erste Stufe) kommt aus dem letzten Log-Wert
     * vor $dayStart (bis zu 7 Tage zurueckgesucht - Grid Rewards aktualisiert
     * mindestens stuendlich, ein leerer 7-Tage-Rueckblick bedeutet also
     * plausibel "keine Archivdaten", nicht nur "seltener Wechsel").
     *
     * ZWEI mit echten Daten gefundene Fallstricke (Dietmar, 29.07.2026:
     * "Gestern sieht anders aus als heute"):
     * 1. "CurrentPrice" speichert EUR/kWh (TibberGridReward::
     *    ApplyCurrentPriceSlot() rechnet den Slot-Preis /100), waehrend
     *    PriceCurve()/TIBBERGR_GetPriceCurve() bereits in ct/kWh liefert -
     *    ohne *100 waren rekonstruierte Tage um den Faktor 100 zu klein.
     * 2. Die Archiv-Log-Zeile aendert sich nicht nur bei echtem Slot-Wechsel,
     *    sondern auch durch wiederholtes Schreiben desselben Werts mit
     *    minimaler Gleitkomma-Abweichung (z.B. 0,1800/0,1801/0,1861 EUR
     *    innerhalb weniger Minuten) - jede Log-Zeile ungefiltert als neue
     *    Stufe zu behandeln erzeugte dadurch viele winzige, falsche
     *    Zwischenstufen statt sauberer Stunden-/Viertelstunden-Bloecke.
     *    Aufeinanderfolgende Werte, die sich um weniger als 0,1 ct/kWh
     *    unterscheiden, gelten deshalb als derselbe Preis (kein Stufenwechsel).
     */
    /**
     * Gleiche Aufloesung fuer JEDEN Tag erzwingen - GENAU 96 Viertelstunden-
     * Buckets, unabhaengig davon, ob die Quelle stuendliche Vorwaerts-Slots
     * (PriceCurve()) oder unregelmaessig lange rekonstruierte Bloecke
     * (Archiv-Reihe vergangener Tage) liefert. Dietmars Fund (29.07.2026):
     * "Heute" fuehlte sich im Tooltip richtig an, andere Tage nicht - eine
     * Zeitraum-Suche im Frontend (priceSlotAt()) hat das nur pro Hover
     * repariert, statt die eigentliche Ursache zu beseitigen: Strompreis und
     * Netzbezug lagen auf UNTERSCHIEDLICH feinen Zeitrastern. Mit exakt
     * demselben 15-Minuten-Raster wie SlotEnergyBars() verhaelt sich jeder
     * Tag identisch zu "Heute", ganz ohne Sonderfall-Code.
     */
    private function ResampleTo15Min(array $slots, int $dayStart, int $dayEnd): array
    {
        $out = [];
        for ($bucketStart = $dayStart; $bucketStart < $dayEnd; $bucketStart += 900) {
            $bucketEnd = $bucketStart + 900;
            $center = $bucketStart + 450;
            $price = null;
            foreach ($slots as $slot) {
                if ($center >= $slot[0] && $center < $slot[1]) {
                    $price = $slot[2];
                    break;
                }
            }
            if ($price !== null) {
                $out[] = [$bucketStart * 1000, $bucketEnd * 1000, $price];
            }
        }
        return $out;
    }

    private function PriceDaySlots(int $dayStart): array
    {
        // strtotime('+1 day', ...) statt +86400: an DST-Tagen (23h im
        // Maerz, 25h im Oktober) sonst 96 Slots, die nicht wirklich
        // Mitternacht-zu-Mitternacht abdecken (Verbund-DST-Audit, 27.08.2026).
        $dayEnd = strtotime('+1 day', $dayStart);
        if ($dayStart >= strtotime('today')) {
            $raw = [];
            foreach ($this->PriceCurve() as $slot) {
                $s = intdiv($slot[0], 1000);
                $e = intdiv($slot[1], 1000);
                if ($e > $dayStart && $s < $dayEnd) {
                    $raw[] = [max($s, $dayStart), min($e, $dayEnd), $slot[2]];
                }
            }
            return $this->ResampleTo15Min($raw, $dayStart, $dayEnd);
        }

        $tid = $this->TibberInstanceID();
        $aid = $this->ArchiveID();
        if ($tid <= 0 || $aid <= 0) {
            return [];
        }
        $vid = @IPS_GetObjectIDByIdent('CurrentPrice', $tid);
        if (!$vid || !IPS_VariableExists($vid) || !@AC_GetLoggingStatus($aid, $vid)) {
            return [];
        }

        // *100: CurrentPrice speichert EUR/kWh, unser Vertrag (wie
        // PriceCurve()) ist ct/kWh.
        $before = @AC_GetLoggedValues($aid, $vid, $dayStart - 7 * 86400, $dayStart, 1);
        $curVal = (is_array($before) && count($before) > 0) ? (float) $before[0]['Value'] * 100 : null;

        $rows = @AC_GetLoggedValues($aid, $vid, $dayStart, $dayEnd, 0);
        if (!is_array($rows)) {
            $rows = [];
        }
        usort($rows, function ($a, $b) { return (int) $a['TimeStamp'] <=> (int) $b['TimeStamp']; });

        $out = [];
        $curTs = $dayStart;
        foreach ($rows as $row) {
            $ts = (int) $row['TimeStamp'];
            $newVal = (float) $row['Value'] * 100;
            // Gleitkomma-Nachschreiben desselben Preises (z.B. wiederholtes
            // Schreiben von 18,00/18,01 ct/kWh) ist KEIN echter Slot-Wechsel -
            // ohne diese Toleranz entstehen viele winzige Falschstufen statt
            // sauberer Stunden-/Viertelstunden-Bloecke.
            if ($curVal !== null && abs($newVal - $curVal) < 0.1) {
                continue;
            }
            // Zu kurze Stufe (z.B. der "vor Tagesbeginn"-Ruecklauf-Wert,
            // Sekunden spaeter durch den ersten echten Log-Eintrag des Tages
            // ueberschrieben) erzeugt eine winzige Zeitluecke im Diagramm -
            // live gefunden (Dietmar 29.07.2026): ein 1-Sekunden-Slot um
            // Mitternacht liess ECharts'/Highcharts' automatische
            // Balkenbreiten-Berechnung fuer den Netzbezug (teilt sich
            // dieselbe Zeitachse) fuer den GESAMTEN Tag sichtbar schrumpfen.
            // Ein zu frueher Wechsel wird deshalb uebersprungen - der neue
            // Wert gilt einfach rueckwirkend als Fortsetzung der laufenden
            // Stufe, statt eine eigene (zu kurze) Stufe zu eroeffnen.
            if ($curVal !== null && ($ts - $curTs) < 60) {
                $curVal = $newVal;
                continue;
            }
            if ($curVal !== null) {
                $out[] = [$curTs, $ts, round($curVal, 2)];
            }
            $curTs = $ts;
            $curVal = $newVal;
        }
        if ($curVal !== null) {
            $out[] = [$curTs, $dayEnd, round($curVal, 2)];
        }
        return $this->ResampleTo15Min($out, $dayStart, $dayEnd);
    }

    /**
     * Jahresvergleich (SMA-Sunny-Portal-Vorbild, Dietmar, 31.07.2026): ein
     * Archivdurchlauf ueber die GESAMTE verfuegbare Historie (nicht auf
     * SPAN_YEARS/5 Jahre begrenzt wie DailyEnergyMap - hier soll bewusst
     * "seit Inbetriebnahme" verglichen werden koennen).
     *
     * GEAENDERT 01.09.2026 (Dietmar: "der August scheint keinen Wert mehr zu
     * haben. Und in der Demo geht 2025 erst ab September los. Ich moechte
     * aber auch dort 2025 komplett."): urspruenglich lief das ueber
     * Monats-Aggregation (level 3) UND verwarf beim Ausreisser-Fix den
     * KOMPLETTEN Monat, sobald irgendein einzelner archivierter Wert darin
     * implausibel war. Bei InverterHubs (mittlerweile behobenem) Modbus-
     * TID-Bug betraf das offenbar fast jeden Monat seit Inbetriebnahme -
     * die historischen Archivwerte bleiben trotz Fix fehlerhaft, deshalb
     * fehlte praktisch das ganze Jahr 2025. Jetzt: TAGES-Aggregation
     * (level 1) ueber dieselbe volle Historie in EINEM Archivdurchlauf,
     * nur der einzelne betroffene TAG wird verworfen und zu Monaten
     * aufsummiert - alle anderen Tage bleiben erhalten. Macht die vorherige
     * "tatsaechlich abgedeckte Stunden"-Hochrechnung (Fund 05.08.2026)
     * ueberfluessig: ein noch laufender Monat hat im Archiv ohnehin nur
     * Zeilen fuer die bereits vergangenen Tage, die Summe stimmt automatisch.
     */
    /**
     * Sind alle Tageszeilen auf 00:00 Uhr ausgerichtet? Das Archiv kann Tagessaetze mit Zeitstempel mitten am Tag liefern
     * (live 15.11.2026: 13.10. 17:20 und 15.10. 07:24, davor schon 18.09.): solche Zeilen sind beschaedigt und duerfen
     * nicht in eine Energiesumme eingehen.
     */
    private function DayRowsAligned($rows): bool
    {
        if (!is_array($rows)) {
            return false;
        }
        foreach ($rows as $r) {
            $ts = (int) ($r['TimeStamp'] ?? 0);
            if ($ts !== strtotime(date('Y-m-d 00:00:00', $ts))) {
                return false;
            }
        }
        return true;
    }

    /**
     * Tageswerte (Avg/Max) fuer EINEN Tag aus den Rohwerten, ohne unplausible Messwerte. 'Avg' ist auf 86400 s bezogen,
     * damit Avg*24/1000 genau die bis jetzt aufgelaufene Energie ergibt (auch am laufenden Tag und an Zeitumstellungstagen).
     */
    private function DayRowFromRaw(int $aid, int $vid, int $d, int $dEnd): ?array
    {
        $raw = @AC_GetLoggedValues($aid, $vid, $d, $dEnd, 0);
        if (!is_array($raw) || count($raw) === 0) {
            return null;
        }
        $sum = 0.0;
        $dur = 0.0;
        $max = 0.0;
        foreach ($raw as $r) {
            $w = (float) ($r['Value'] ?? 0);
            if (!is_finite($w) || abs($w) > self::IMPLAUSIBLE_POWER_W) {
                continue;
            }
            $t = max((float) $r['TimeStamp'], (float) $d);
            $len = min((float) $r['TimeStamp'] + (float) ($r['Duration'] ?? 0), (float) $dEnd) - $t;
            if ($len <= 0) {
                continue;
            }
            $sum += $w * $len;
            $dur += $len;
            $max = max($max, $w);
        }
        if ($dur <= 0) {
            return null;
        }
        return ['TimeStamp' => $d, 'Avg' => $sum / 86400.0, 'Max' => $max];
    }

    /**
     * Tagesaggregate mit Rueckfall. Ein einziger beschaedigter Tagesdatensatz im
     * Archiv (live gefunden 19.09.2026: Tagessatz vom 18.09. mit Zeitstempel
     * mitten am Tag statt 00:00 Uhr) laesst AC_GetAggregatedValues() fuer JEDEN
     * Zeitraum, der ihn enthaelt, komplett FALSE liefern ("Ungueltige Aggregation
     * day") - der ganze Jahresvergleich blieb dadurch leer. Deshalb: erst am Stueck,
     * bei FALSE monatsweise, bei FALSE tageweise; ein Tag, der auch einzeln
     * scheitert, wird aus den Rohwerten berechnet.
     * 15.11.2026: Seit 13.10. liefert das Archiv fuer die PV-Leistung teils LEERE Ergebnisse oder Zeilen mitten am Tag
     * statt FALSE. Leer/unausgerichtet gilt jetzt wie FALSE (sonst fehlten ganze Tage), und der Rohwert-Rueckfall bezieht
     * sich auf 86400 s statt auf die bisher vergangene Zeit (sonst war der laufende Tag zu hoch).
     */
    private function DayAggregatesResilient(int $aid, int $vid, int $start, int $end): array
    {
        $all = @AC_GetAggregatedValues($aid, $vid, self::AGG_DAY, $start, $end, 0);
        if ($this->DayRowsAligned($all)) {
            return $all;
        }
        $out = [];
        $m = strtotime(date('Y-m-01 00:00:00', $start));
        while ($m < $end) {
            $mEnd = min(strtotime('+1 month', $m), $end);
            $chunk = @AC_GetAggregatedValues($aid, $vid, self::AGG_DAY, max($m, $start), $mEnd, 0);
            if ($this->DayRowsAligned($chunk)) {
                $out = array_merge($out, $chunk);
            } else {
                for ($d = strtotime(date('Y-m-d 00:00:00', max($m, $start))); $d < $mEnd; $d = strtotime('+1 day', $d)) {
                    $dEnd = min(strtotime('+1 day', $d), $end);
                    $one = @AC_GetAggregatedValues($aid, $vid, self::AGG_DAY, $d, $dEnd, 0);
                    $good = [];
                    if ($this->DayRowsAligned($one)) {
                        // nur Saetze, deren Zeitstempel wirklich in diesen Tag fallen
                        foreach ($one as $r) {
                            if ((int) ($r['TimeStamp'] ?? 0) >= $d && (int) $r['TimeStamp'] < $dEnd) {
                                $good[] = $r;
                            }
                        }
                    }
                    if (count($good) > 0) {
                        $out = array_merge($out, $good);
                        continue;
                    }
                    $row = $this->DayRowFromRaw($aid, $vid, $d, $dEnd);
                    if ($row !== null) {
                        $out[] = $row;
                    }
                }
            }
            $m = strtotime('+1 month', $m);
        }
        // Das Archiv liefert bei einer Abfrage bis zum Monatsende auch die Zeile des Folgetags mit: die Monatsabfragen
        // ueberlappen sich dadurch um genau diese Zeile. Je Zeitstempel nur eine Zeile behalten (sonst zaehlt der erste
        // Tag jedes Monats doppelt).
        $eindeutig = [];
        foreach ($out as $r) {
            $eindeutig[(int) $r['TimeStamp']] = $r;
        }
        ksort($eindeutig);
        return array_values($eindeutig);
    }

    private function MonthlyEnergyMap(int $aid, int $vid, int $start, int $end): array
    {
        if ($vid <= 0 || !IPS_VariableExists($vid) || !@AC_GetLoggingStatus($aid, $vid)) {
            return [];
        }
        $data = $this->DayAggregatesResilient($aid, $vid, $start, $end);
        $out = [];
        $pf = $this->PowerUnitFactor($vid);
        foreach ($data as $row) {
            if (!isset($row['Avg'])) {
                continue;
            }
            if ($this->RowHasImplausiblePower($row, $pf)) {
                $fix = $this->DayKwhWithoutImplausible($aid, $vid, (int) $row['TimeStamp'], $pf);
                if ($fix === null) {
                    $this->SendDebug(
                        __FUNCTION__,
                        NRGDASH_Text::t('Implausible archive value discarded: variable #%d, %s, max=%.0f W', $vid, date('d.m.Y', (int) $row['TimeStamp']), (float) ($row['Max'] ?? 0)),
                        0
                    );
                    continue;
                }
                $this->SendDebug(
                    __FUNCTION__,
                    NRGDASH_Text::t('Implausible sample skipped, day recomputed from raw values: variable #%d, %s, %.2f kWh', $vid, date('d.m.Y', (int) $row['TimeStamp']), $fix),
                    0
                );
                $ymFix = date('Y-n', (int) $row['TimeStamp']);
                $out[$ymFix] = ($out[$ymFix] ?? 0.0) + $fix;
                continue;
            }
            $kwh = ((float) $row['Avg']) * $pf * 24.0 / 1000.0;
            if (!is_finite($kwh) || $kwh < 0) {
                continue;
            }
            $ym = date('Y-n', (int) $row['TimeStamp']);
            $out[$ym] = ($out[$ym] ?? 0.0) + $kwh;
        }
        foreach ($out as $ym => $v) {
            $out[$ym] = round($v, 2);
        }
        return $out;
    }

    /**
     * Konfiguration fuer die "erwartete Leistung" im Jahresvergleich
     * (Dietmar, 31.07.2026: "Wie sieht es mit der Prognostizierten Leistung
     * aus?" - Prognose hat dafuer noch kein Konzept, siehe Recherche vom
     * selben Tag, deshalb bewusst zurueck in Monitor statt auf ein neues
     * Prognose-Feature zu warten). Attribut statt Property (Muster:
     * ReviewHintDismissed) - wird ueber einen eigenen Dialog IN der
     * Kachel gespeichert, nicht ueber die Instanz-Konfigurationsform.
     */
    private function YearCompareConfig(): array
    {
        $raw = (string) $this->ReadAttributeString('YearCompareConfig');
        $cfg = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($cfg)) {
            $cfg = [];
        }
        $cfg['specificYield'] = (float) ($cfg['specificYield'] ?? 0);
        $cfg['kwp'] = (float) ($cfg['kwp'] ?? 0);
        $cfg['useAutoKwp'] = (bool) ($cfg['useAutoKwp'] ?? true);
        $pct = is_array($cfg['monthlyPct'] ?? null) ? $cfg['monthlyPct'] : [];
        $cfg['monthlyPct'] = array_map(function ($i) use ($pct) {
            return (float) ($pct[$i] ?? 0);
        }, range(0, 11));
        return $cfg;
    }

    /**
     * Manuell nachgetragene Vorjahreswerte, siehe RegisterAttributeString()
     * in Create(). Rueckgabe: [Jahr(string) => [Monat 1-12(int) => kWh]].
     */
    private function ManualHistory(): array
    {
        $raw = (string) $this->ReadAttributeString('ManualHistory');
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return [];
        }
        $out = [];
        foreach ($data as $year => $months) {
            if (!is_array($months)) {
                continue;
            }
            $row = [];
            foreach ($months as $m => $kwh) {
                $m = (int) $m;
                if ($m >= 1 && $m <= 12 && is_numeric($kwh)) {
                    $row[$m] = (float) $kwh;
                }
            }
            if (count($row) > 0) {
                $out[(string) (int) $year] = $row;
            }
        }
        return $out;
    }

    private function SaveManualHistory(array $req): array
    {
        $year = (string) (int) ($req['year'] ?? 0);
        $months = is_array($req['months'] ?? null) ? $req['months'] : [];
        $history = $this->ManualHistory();
        if ($year === '0') {
            return $history;
        }
        $row = [];
        foreach (range(1, 12) as $m) {
            $v = $months[(string) $m] ?? $months[$m] ?? null;
            if ($v !== null && $v !== '' && is_numeric($v)) {
                $row[(string) $m] = round((float) $v, 2);
            }
        }
        if (count($row) > 0) {
            $history[$year] = $row;
        } else {
            unset($history[$year]);
        }
        $this->WriteAttributeString('ManualHistory', json_encode($history));
        return $this->ManualHistory();
    }

    private function SaveYearCompareConfig(array $req): array
    {
        $cfg = [
            'specificYield' => (float) ($req['specificYield'] ?? 0),
            'kwp'           => (float) ($req['kwp'] ?? 0),
            'useAutoKwp'    => (bool) ($req['useAutoKwp'] ?? true),
            'monthlyPct'    => array_map(function ($i) use ($req) {
                $p = is_array($req['monthlyPct'] ?? null) ? $req['monthlyPct'] : [];
                return (float) ($p[$i] ?? 0);
            }, range(0, 11)),
        ];
        $this->WriteAttributeString('YearCompareConfig', json_encode($cfg));
        return $cfg;
    }

    /**
     * kWh/kWp ("Spezifischer Anlagenertrag") braucht die Anlagenleistung -
     * bevorzugt aus dem Prognose-Modul (PVF_GetGenerators()), sonst aus der
     * manuellen Eingabe im Dialog ("useAutoKwp" schaltet um, nur anwaehlbar
     * wenn eine Prognose-Instanz gefunden wurde - Dietmar, 31.07.2026: "was
     * machen wir, wenn ein Nutzer die Prognose nicht installiert hat?").
     */
    private function BuildYearCompare(?array $cfg = null): array
    {
        $cfg = $cfg ?? $this->YearCompareConfig();
        $aid = $this->ArchiveID();
        $pvID = $this->PvPowerID();
        $end = time();
        // 20 Jahre zurueck ist grosszuegig genug fuer "seit Inbetriebnahme"
        // bei jeder realistischen PV-Anlage, ohne bei jedem Aufruf erst die
        // tatsaechlich fruehste Logzeile separat ermitteln zu muessen.
        $start = strtotime('-20 years', $end);
        $monthly = ($aid > 0) ? $this->MonthlyEnergyMap($aid, $pvID, $start, $end) : [];

        $years = [];
        foreach (array_keys($monthly) as $ym) {
            $y = (int) explode('-', $ym)[0];
            if (!in_array($y, $years, true)) {
                $years[] = $y;
            }
        }
        sort($years);

        $data = [];
        foreach ($years as $y) {
            $row = [];
            for ($m = 1; $m <= 12; $m++) {
                $row[] = $monthly[$y . '-' . $m] ?? null;
            }
            $data[(string) $y] = $row;
        }

        // Manuell nachgetragene Vorjahreswerte einmischen - nur dort, wo das
        // Archiv selbst KEINEN Wert liefert (echte Messwerte haben immer
        // Vorrang, ein manueller Nachtrag ueberschreibt nie eine reale
        // Zaehlerablesung). Ergaenzt bei Bedarf auch komplett neue Jahre
        // (z.B. die Zeit vor Inbetriebnahme des Archivs).
        foreach ($this->ManualHistory() as $y => $months) {
            if (!isset($data[$y])) {
                $data[$y] = array_fill(0, 12, null);
                if (!in_array((int) $y, $years, true)) {
                    $years[] = (int) $y;
                }
            }
            foreach ($months as $m => $kwh) {
                if ($data[$y][$m - 1] === null) {
                    $data[$y][$m - 1] = $kwh;
                }
            }
        }
        sort($years);

        // Laufendes Jahr NICHT in den Mittelwert einrechnen (Dietmar,
        // 05.08.2026: bei Monaten ohne jegliche Vorjahres-Historie - z.B.
        // kurz nach Inbetriebnahme - waere der "Mittelwert" sonst trivial
        // identisch mit dem laufenden Jahr selbst, weil es der einzige
        // eingerechnete Wert ist. Der Mittelwert soll ein Vergleichsmaßstab
        // aus abgeschlossenen Jahren sein, nicht teilweise sich selbst
        // enthalten.
        $currentYear = (int) date('Y', $end);
        $mittelwert = [];
        for ($m = 0; $m < 12; $m++) {
            $sum = 0.0;
            $n = 0;
            foreach ($data as $y => $row) {
                if ((int) $y === $currentYear) {
                    continue;
                }
                if ($row[$m] !== null) {
                    $sum += $row[$m];
                    $n++;
                }
            }
            $mittelwert[] = $n > 0 ? round($sum / $n, 2) : null;
        }

        $model = $this->PvfModel();
        $autoKwp = ($model !== null) ? (float) ($model['totalKwp'] ?? 0) : 0.0;
        $kwp = ($cfg['useAutoKwp'] && $autoKwp > 0) ? $autoKwp : $cfg['kwp'];

        // Erwartete Monatswerte = spezifischer Jahresertrag (kWh/kWp) x kWp x
        // Monatsanteil (%) - EINFACHE, unveraendert vom Nutzer eingegebene
        // Zielkurve (kein Wettermodell), analog zum SMA-Dialog. Nur wenn
        // beide Faktoren (kWp UND spezifischer Ertrag) tatsaechlich gesetzt
        // sind, sonst bleibt 'expected' leer statt einer Nulllinie.
        $expected = null;
        $expectedTotal = $cfg['specificYield'] * $kwp;
        if ($kwp > 0 && $cfg['specificYield'] > 0) {
            $expected = array_map(function ($pct) use ($expectedTotal) {
                return round($expectedTotal * $pct / 100.0, 2);
            }, $cfg['monthlyPct']);
        }

        return [
            'years'      => $years,
            'data'       => $data,
            'mittelwert' => $mittelwert,
            'kwp'        => $kwp > 0 ? $kwp : null,
            'autoKwp'    => $autoKwp > 0 ? $autoKwp : null,
            'expected'   => $expected,
            'config'     => $cfg,
            // Fuers Nachtrags-Dialog (Vorbelegung beim erneuten Bearbeiten
            // eines bereits nachgetragenen Jahres) - NICHT dasselbe wie
            // 'data', das enthaelt bereits die Archiv-Vorrang-Mischung.
            'manualHistory' => $this->ManualHistory(),
        ];
    }

    private function PvfInstanceID(): int
    {
        $cfg = $this->readIntProperty('PvfInstance', 0);
        if ($cfg > 0 && IPS_InstanceExists($cfg)
            && IPS_GetInstance($cfg)['ModuleInfo']['ModuleID'] === self::PVF_GUID) {
            return $cfg;
        }
        $ids = @IPS_GetInstanceListByModuleID(self::PVF_GUID);
        return $this->pickSingleActiveInstance($ids);
    }

    /**
     * Automatische Partner-Erkennung (Dietmar, 12.09.2026): bisher nur bei
     * GENAU EINER Instanz des Partnermoduls - eine zusaetzliche, abgeschaltete
     * Instanz (z. B. "Tibber Grid Rewards (Demo-Backend)") blockierte die
     * Erkennung komplett. Jetzt: eine Instanz -> diese; mehrere -> die einzige
     * AKTIVE (Status 102); mehrere aktive -> 0 (nicht raten, dann gilt die
     * Instanz-Eigenschaft).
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

    private function EmsInstanceID(): int
    {
        $ids = @IPS_GetInstanceListByModuleID(self::EMS_GUID);
        return $this->pickSingleActiveInstance($ids);
    }

    /**
     * Versteckter Entwickler-Szenarienvergleich (17.09.2026) - nur aktiv,
     * wenn Dietmar die NICHT im Formular sichtbare Property
     * 'DevScenarioCompare' per Skript/eval gesetzt hat. Ruft
     * EMS_SimulateDayPlanScenarios() mit dessen eigenem Referenzset (4
     * Faelle, siehe EMS-Vertrag) - rein lesend, keine Aenderung an der
     * echten Anlagensteuerung.
     */
    private function ScenarioCompareAvailable(): bool
    {
        return $this->ReadPropertyBoolean('DevScenarioCompare')
            && $this->EmsInstanceID() > 0
            && function_exists('EMS_SimulateDayPlanScenarios');
    }

    private function BuildScenarios(): array
    {
        if (!$this->ScenarioCompareAvailable()) {
            return [];
        }
        try {
            // Trotz dokumentiertem Default "array $ibnDaten = []" verlangt
            // EMS_SimulateDayPlanScenarios() live zwingend beide Argumente
            // (Fund 17.09.2026: "Too few arguments... exactly 2 expected") -
            // leeres Array explizit mitgeben statt sich auf den PHP-Default
            // zu verlassen, sonst liefert der Aufruf still gar nichts.
            $result = @EMS_SimulateDayPlanScenarios($this->EmsInstanceID(), []);
        } catch (\Throwable $e) {
            return [];
        }
        if (is_string($result)) {
            $result = json_decode($result, true);
        }
        return is_array($result) ? $result : [];
    }

    private function LfcInstanceID(): int
    {
        $ids = @IPS_GetInstanceListByModuleID(self::LFC_GUID);
        return $this->pickSingleActiveInstance($ids);
    }

    private function StromGedachtInstanceID(): int
    {
        $ids = @IPS_GetInstanceListByModuleID(self::STROMGEDACHT_GUID);
        return $this->pickSingleActiveInstance($ids);
    }

    // Farben/Namen je StromGedacht-Ampelzustand - 1:1 aus der StromGedacht-
    // Kachel uebernommen (Verbund-Abstimmung, 21.08.2026, fuer optische
    // Konsistenz). Zustand 2 (Gelb) ist laut StromGedacht veraltet und
    // kommt praktisch nicht mehr vor, bleibt aber definiert statt zu fehlen.
    private const AMPEL_COLORS = [
        -1 => ['name' => 'Super green — use preferentially', 'color' => '#00BFA5'],
        1  => ['name' => 'Green — as usual',            'color' => '#00C853'],
        2  => ['name' => 'Yellow',                          'color' => '#FFD600'],
        3  => ['name' => 'Orange — reduce',           'color' => '#FF6D00'],
        4  => ['name' => 'Red — avoid',                'color' => '#D50000'],
    ];

    /**
     * StromGedacht-Netzampel-Vorschau (Dietmar, 21.08.2026, relayed ueber
     * die StromGedacht-Sitzung) - SGW_GetForecast() liefert IMMER alle
     * aktivierten Quellen gemischt, hier auf source==='stromgedacht'
     * gefiltert (Vertrag SGW_GetForecast, contractVersion 1.0). Horizont
     * fest 48h ab jetzt (StromGedachts eigene API-Grenze, nicht
     * veraenderbar). Lazy geladen wie BuildDayPlan() - kein Teil des
     * Haupt-Payloads.
     */
    private function BuildStromGedacht(): array
    {
        $id = $this->StromGedachtInstanceID();
        if ($id <= 0 || !function_exists('SGW_GetForecast')) {
            return ['hasStromGedacht' => false, 'segments' => []];
        }
        $start = time();
        $end = $start + 48 * 3600;
        $raw = @SGW_GetForecast($id, $start, $end);
        $segments = [];
        if (is_array($raw)) {
            foreach ($raw as $e) {
                if (($e['source'] ?? '') !== 'stromgedacht') {
                    continue;
                }
                $segments[] = [
                    'from'  => (int) ($e['from'] ?? 0) * 1000,
                    'to'    => (int) ($e['to'] ?? 0) * 1000,
                    'value' => (int) ($e['value'] ?? 1),
                ];
            }
        }
        $this->AmpelStore($segments, time());
        // Heute ab 00:00: die Prognose beginnt erst bei "jetzt" - die Ampel der schon
        // vergangenen Stunden kommt aus dem gemerkten Verlauf bzw. (max. 4 Tage zurueck,
        // hoechstens alle 30 Minuten) direkt von der API. Sonst bliebe der linke Teil
        // der Leiste im Tagesplan "Heute" leer (Dietmar, 12.10.2026).
        $segments = array_merge($this->AmpelTodayPast($start), $segments);
        return ['hasStromGedacht' => true, 'segments' => $segments];
    }

    /** Ampel-Segmente [{from,to,value}] von heute 00:00 bis $nowTs aus Speicher, ggf. API-Nachladen. */
    private function AmpelTodayPast(int $nowTs): array
    {
        $dayStart = (int) strtotime('today');
        $read = function () use ($dayStart) {
            $map = json_decode((string) $this->ReadAttributeString('AmpelHistory'), true);
            $day = is_array($map) ? ($map[date('Y-m-d', $dayStart)] ?? null) : null;
            return is_array($day) ? (array) ($day['seg'] ?? []) : [];
        };
        $segs = $read();
        $first = count($segs) ? min(array_map(static fn($x) => (int) $x[0], $segs)) : PHP_INT_MAX;
        if ($first > ($dayStart + 60) * 1000 && (time() - (int) $this->ReadAttributeInteger('AmpelBackfillAt')) > 1800) {
            $this->WriteAttributeInteger('AmpelBackfillAt', time());
            $id = $this->StromGedachtInstanceID();
            $zip = $id > 0 ? trim((string) @IPS_GetProperty($id, 'ZipCode')) : '';
            if ($zip !== '') {
                $url = 'https://api.stromgedacht.de/v1/statesRelative?zip=' . urlencode($zip) . '&hoursInPast=96&hoursInFuture=1';
                $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 6]]));
                $data = is_string($body) ? json_decode($body, true) : null;
                if (is_array($data) && isset($data['states']) && is_array($data['states'])) {
                    $api = [];
                    foreach ($data['states'] as $st) {
                        if (!isset($st['from'], $st['to'], $st['state'])) { continue; }
                        $api[] = ['from' => (int) strtotime((string) $st['from']) * 1000,
                                  'to' => (int) strtotime((string) $st['to']) * 1000,
                                  'value' => (int) $st['state']];
                    }
                    $this->AmpelStore($api, time());
                    $segs = $read();
                }
            }
        }
        $out = [];
        $cut = $nowTs * 1000;
        foreach ($segs as $x) {
            $from = (int) $x[0]; $to = min((int) $x[1], $cut);
            if ($to > $from) { $out[] = ['from' => $from, 'to' => $to, 'value' => (int) $x[2]]; }
        }
        return $out;
    }

    /**
     * Netzampel-Verlauf je Kalendertag (Dietmar, 12.10.2026: "Netzampel auch fuer alte
     * Tage"): StromGedacht liefert per API nur etwa 4 Tage Vergangenheit (hoursInPast
     * <= 96) und das StromGedacht-Modul selbst keine Vergangenheit. Deshalb werden
     * alle gesehenen Segmente je Tag gemerkt ('AmpelHistory': Y-m-d => {ts, seg}),
     * ein Tag gilt als vollstaendig, wenn er NACH seinem Ende gespeichert wurde.
     * Aeltere Tage fuellen sich ab jetzt von selbst; 16 Tage werden gehalten.
     */
    private function AmpelStore(array $segments, int $fetchedAt): void
    {
        if (count($segments) === 0) {
            return;
        }
        $raw = (string) $this->ReadAttributeString('AmpelHistory');
        $map = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($map)) { $map = []; }
        $byDay = [];
        foreach ($segments as $seg) {
            $from = (int) ($seg['from'] ?? 0); $to = (int) ($seg['to'] ?? 0);
            if ($to <= $from) { continue; }
            $d = (int) strtotime('today', (int) ($from / 1000));
            while ($d * 1000 < $to) {
                $dEnd = (int) strtotime('+1 day', $d);
                $a = max($from, $d * 1000); $b = min($to, $dEnd * 1000);
                if ($b > $a) { $byDay[date('Y-m-d', $d)][] = [$a, $b, (int) ($seg['value'] ?? 1)]; }
                $d = $dEnd;
            }
        }
        foreach ($byDay as $day => $segs) {
            $dayStart = (int) strtotime($day . ' 00:00:00');
            $dayEnd = (int) strtotime('+1 day', $dayStart);
            $old = $map[$day] ?? null;
            // Eine bereits vollstaendige Speicherung nicht durch eine unvollstaendigere ersetzen
            if ($old !== null && (int) ($old['ts'] ?? 0) >= $dayEnd) { continue; }
            // Zusammenfuehren: neue Segmente gelten in ihrem Zeitbereich, davor/danach bleibt Altes
            $nMin = min(array_map(static fn($x) => $x[0], $segs));
            $nMax = max(array_map(static fn($x) => $x[1], $segs));
            $keep = [];
            foreach ((array) ($old['seg'] ?? []) as $o) {
                if ($o[1] <= $nMin || $o[0] >= $nMax) { $keep[] = $o; }
                else {
                    if ($o[0] < $nMin) { $keep[] = [$o[0], $nMin, $o[2]]; }
                    if ($o[1] > $nMax) { $keep[] = [$nMax, $o[1], $o[2]]; }
                }
            }
            $merged = array_merge($keep, $segs);
            usort($merged, static fn($a, $b) => $a[0] <=> $b[0]);
            $map[$day] = ['ts' => $fetchedAt, 'seg' => $merged];
        }
        $limit = date('Y-m-d', (int) strtotime('-16 days'));
        foreach (array_keys($map) as $k) { if ($k < $limit) { unset($map[$k]); } }
        $this->WriteAttributeString('AmpelHistory', json_encode($map));
    }

    /** Segmente [{from,to,value}] eines vergangenen Tages (aus Speicher, ggf. frisch von der API). */
    private function AmpelForPastDay(int $dayStart, int $dayEnd): array
    {
        $id = $this->StromGedachtInstanceID();
        if ($id <= 0) {
            return [];
        }
        $key = date('Y-m-d', $dayStart);
        $read = function () use ($key) {
            $map = json_decode((string) $this->ReadAttributeString('AmpelHistory'), true);
            return is_array($map) ? ($map[$key] ?? null) : null;
        };
        $day = $read();
        $complete = $day !== null && (int) ($day['ts'] ?? 0) >= $dayEnd;
        // Hoechstens ~4 Tage zurueck von der API holen
        if (!$complete && (time() - $dayStart) <= 4 * 86400 - 3600) {
            $zip = trim((string) @IPS_GetProperty($id, 'ZipCode'));
            if ($zip !== '') {
                $url = 'https://api.stromgedacht.de/v1/statesRelative?zip=' . urlencode($zip) . '&hoursInPast=96&hoursInFuture=1';
                $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 8]]));
                $data = is_string($body) ? json_decode($body, true) : null;
                if (is_array($data) && isset($data['states']) && is_array($data['states'])) {
                    $segs = [];
                    foreach ($data['states'] as $st) {
                        if (!isset($st['from'], $st['to'], $st['state'])) { continue; }
                        $segs[] = ['from' => (int) strtotime((string) $st['from']) * 1000,
                                   'to' => (int) strtotime((string) $st['to']) * 1000,
                                   'value' => (int) $st['state']];
                    }
                    $this->AmpelStore($segs, time());
                    $day = $read();
                }
            }
        }
        if ($day === null) {
            return [];
        }
        $out = [];
        foreach ((array) ($day['seg'] ?? []) as $s) {
            $out[] = ['from' => (int) $s[0], 'to' => (int) $s[1], 'value' => (int) $s[2]];
        }
        return $out;
    }

    // Farben/Namen je EMS_OP_*-Konstante - 1:1 aus EMS::getPlanActions()
    // uebernommen (Verbund-Abstimmung, 20.08.2026). Standby/Backup sind
    // Live-Betriebszustaende, keine geplanten - bleiben aussen vor.
    // GridRewards (7) kam mit EMS 0.29.2 dazu (10.09.2026): vergangene
    // Tagesplan-Slots koennen das jetzt rueckwirkend aus dem Archiv zeigen.
    // Unbekannte op-Werte fallen auf denselben Grauton wie "Automatik"
    // zurueck, statt zu fehlen.
    private const PLAN_OP_COLORS = [
        0 => ['name' => 'Automatic',                 'color' => '#AAAAAA'],
        1 => ['name' => 'PV self-consumption (charge)',  'color' => '#4CAF50'],
        2 => ['name' => 'Charge from grid',                 'color' => '#2962FF'],
        3 => ['name' => 'Self-consumption (discharge)',  'color' => '#FF9800'],
        5 => ['name' => 'Feed in',                 'color' => '#9C27B0'],
        7 => ['name' => 'Grid Rewards (Tibber)',      'color' => '#E91E63'],
    ];

    /**
     * EMS-Tagesplan (heute+morgen, Viertelstunden-Slots) + optional PV-/
     * Lastprognose direkt von PVPrognose/Lastprognose (NICHT ueber EMS
     * proxied - EMS' ausdruecklicher Wunsch, 20.08.2026, um keine
     * unnoetige Kopplung zwischen den Prognose-Modulen und EMS
     * einzufuehren). Alles in EINEM Aufruf, wie der Rest des Payloads -
     * kein Nachladen bei Reiterwechsel.
     */
    /**
     * Trockenlauf / "nur beobachtend" aus EMS_GetCurrentDecision() (Vertrag 1.1:
     * dryRun, observeOnly, observeReason). Die Logik haengt nur an diesen Feldern; der fruehere
     * Textrueckfall ueber den Statustext ist entfernt (EMS liefert ueberall Vertrag 1.1).
     */
    private function BuildDecisionFlags(int $emsId): array
    {
        $out = ['dryRun' => false, 'observeOnly' => false, 'observeReason' => ''];
        if ($emsId <= 0 || !function_exists('EMS_GetCurrentDecision')) {
            return $out;
        }
        $d = @EMS_GetCurrentDecision($emsId);
        if (!is_array($d)) {
            return $out;
        }
        $out['dryRun'] = (bool) ($d['dryRun'] ?? false);
        $out['observeOnly'] = (bool) ($d['observeOnly'] ?? false);
        $out['observeReason'] = (string) ($d['observeReason'] ?? '');
        return $out;
    }

    /**
     * Manuelle Tagesplan-Eintraege (EMS 0.76.0, Vertrag manualplan 1.0): EMS_GetManualPlan() liefert
     * contractVersion, now, revision, maxEntries, actions[], entries[]. Ist die Funktion in der installierten
     * EMS-Version nicht vorhanden, bleibt 'available' false und das Frontend nennt den Grund.
     */
    private function BuildManualPlan(): array
    {
        $emsId = $this->EmsInstanceID();
        if ($emsId <= 0) {
            return ['available' => false, 'hint' => NRGDASH_Text::t('EMS not found.')];
        }
        if (!function_exists('EMS_GetManualPlan') || !function_exists('EMS_SetManualPlan')) {
            return ['available' => false, 'hint' => NRGDASH_Text::t('Update EMS - the installed version does not know the manual entries yet (from EMS 0.76.0).')];
        }
        try {
            $r = @EMS_GetManualPlan($emsId);
            if (is_string($r)) {
                $r = json_decode($r, true);
            }
        } catch (\Throwable $e) {
            return ['available' => false, 'hint' => NRGDASH_Text::t('Update EMS - the installed version does not know the manual entries yet (from EMS 0.76.0).')];
        }
        if (!is_array($r) || !isset($r['entries']) || !is_array($r['entries'])) {
            return ['available' => false, 'hint' => NRGDASH_Text::t('EMS delivers no manual entries (incomplete response).')];
        }
        $actions = [];
        foreach ((array) ($r['actions'] ?? []) as $a) {
            if (is_array($a) && isset($a['value'])) {
                $actions[] = ['value' => (int) $a['value'], 'key' => (string) ($a['key'] ?? ''), 'label' => (string) ($a['label'] ?? ''), 'usesPower' => !empty($a['usesPower'])];
            }
        }
        $entries = [];
        foreach ($r['entries'] as $e) {
            if (!is_array($e)) {
                continue;
            }
            $entries[] = [
                'id'     => $e['id'] ?? null,
                'date'   => (string) ($e['date'] ?? ''),
                'from'   => (string) ($e['from'] ?? ''),
                'to'     => (string) ($e['to'] ?? ''),
                'action' => (int) ($e['action'] ?? 0),
                'power'  => (int) ($e['power'] ?? 0),
                'state'  => (string) ($e['state'] ?? ''),
                'ok'     => !isset($e['ok']) || (bool) $e['ok'],
                'text'   => (string) ($e['text'] ?? ''),
            ];
        }
        return ['available' => true, 'plan' => [
            'revision'   => (string) ($r['revision'] ?? ''),
            'maxEntries' => (int) ($r['maxEntries'] ?? 50),
            'actions'    => $actions,
            'entries'    => $entries,
        ]];
    }

    /** Wallbox-Quellen fuer die Ladefenster im Tagesplan: [Modul-GUID, Vertragsfunktion] (ChargerHub, OCPPHub, ChargerEEBUSHub). */
    private const CHARGER_SOURCES = [
        ['{9256C34E-5CFD-4F37-8BFE-E65390EBB37C}', 'CHUB_GetFunctions'],
        ['{81D3E328-9E12-43A9-825A-F7888530868C}', 'OHUB_GetFunctions'],
        ['{45A53474-81B3-4A59-BDD9-B0C3CCBFE6BF}', 'CHEEB_GetFunctions'],
    ];

    /**
     * Ladevorgaenge aus einer Leistungsreihe [[ms, W], ...] (5-Minuten-Mittel): zusammenhaengende Punkte ueber $minW, Luecken (vom Ende des
     * letzten Punkts bis zum naechsten) bis $gapMs gehoeren dazu. Ein Punkt gilt fuer seine 5 Minuten, das Ende liegt also 300 s nach dem letzten Punkt.
     * @return array<int,array{0:int,1:int}> [[vonMs, bisMs], ...]
     */
    private static function chargeSegments(array $series, float $minW = 100.0, int $gapMs = 900000): array
    {
        $segs = [];
        $cur = null;
        foreach ($series as [$t, $w]) {
            if ((float) $w <= $minW) {
                continue;
            }
            $t = (int) $t;
            if ($cur !== null && $t - $cur[1] <= $gapMs) {
                $cur[1] = $t + 300000;
            } else {
                if ($cur !== null) {
                    $segs[] = $cur;
                }
                $cur = [$t, $t + 300000];
            }
        }
        if ($cur !== null) {
            $segs[] = $cur;
        }
        return $segs;
    }

    /**
     * Geplante Ladefenster ('planWindows', charger 1.15: [{from, to [, powerW]}] in Unixzeit, nur nicht beendete) auf den Zeitraum
     * [$fromS, $toS) zuschneiden. Kaputte Eintraege (to <= from, keine Zahlen) entfallen. @return array<int,array{0:int,1:int,2:?int}> in Millisekunden
     */
    private static function clipPlanWindows($windows, int $fromS, int $toS): array
    {
        $out = [];
        if (!is_array($windows)) {
            return $out;
        }
        foreach ($windows as $w) {
            if (!is_array($w) || !isset($w['from'], $w['to']) || !is_numeric($w['from']) || !is_numeric($w['to'])) {
                continue;
            }
            $a = max((int) $w['from'], $fromS);
            $b = min((int) $w['to'], $toS);
            if ($b <= $a) {
                continue;
            }
            $out[] = [$a * 1000, $b * 1000, isset($w['powerW']) && is_numeric($w['powerW']) ? (int) round((float) $w['powerW']) : null];
        }
        usort($out, static fn ($x, $y) => $x[0] <=> $y[0]);
        return $out;
    }

    /**
     * Wallbox-Streifen fuer den Tagesplan (Dietmar/EMS 23.11.2026: "je Wallbox ein Balken mit den geplanten Ladefenstern ueber dem
     * Preisverlauf"): je Wallbox die geplanten Fenster (nur aus dem Vertragsfeld planWindows, sofern der Anbieter es liefert) und
     * das tatsaechliche Laden aus dem Archiv der Leistungsvariable (Rueckgriff aufs Archiv: planWindows enthaelt nur nicht beendete
     * Fenster, Vergangenes kommt deshalb aus dem Archiv). Quellen: ChargerHub, OCPPHub, ChargerEEBUSHub und Wallboxen anderer Autoren
     * ueber die allgemeine Fremdsuche. Doppel (gleiche Leistungsvariable oder deviceSerial) nur einmal. Wallboxen ohne Plan und ohne
     * Laden im Zeitraum bekommen keinen Streifen. $actualTo = bis wann das Archiv gelesen wird (nie in die Zukunft).
     * @return array<int,array{label:string,plan:array,actual:array,calibrating:?bool,maxPowerW:?int}>
     */
    private function WallboxLanes(int $fromS, int $toS, int $actualTo, bool $withPlan): array
    {
        $entries = [];
        foreach (self::CHARGER_SOURCES as [$guid, $fn]) {
            if (!function_exists($fn)) {
                continue;
            }
            foreach ((array) @IPS_GetInstanceListByModuleID($guid) as $id) {
                try {
                    $data = call_user_func($fn, (int) $id);
                } catch (\Throwable $e) {
                    continue;
                }
                if (is_string($data)) {
                    $data = json_decode($data, true);
                }
                if (!is_array($data) || $data === []) {
                    continue;
                }
                $list = (array_keys($data) === range(0, count($data) - 1)) ? $data : [$data];
                foreach ($list as $e) {
                    if (is_array($e) && (string) ($e['contractType'] ?? ($e['function'] ?? '')) === 'charger') {
                        $e['_instanceID'] = (int) $id;
                        $entries[] = $e;
                    }
                }
            }
        }
        foreach ($this->discoverForeignByType('charger') as $e) {
            $entries[] = $e;
        }
        $aid = $this->ArchiveID();
        $lanes = [];
        $seenPid = [];
        $seenSn = [];
        foreach ($entries as $e) {
            $pid = (int) ($e['powerID'] ?? 0);
            $sn = trim((string) ($e['deviceSerial'] ?? ''));
            if (!empty($e['duplicateOf']) || ($pid > 0 && isset($seenPid[$pid])) || ($sn !== '' && isset($seenSn[$sn]))) {
                continue;
            }
            if ($pid > 0) {
                $seenPid[$pid] = true;
            }
            if ($sn !== '') {
                $seenSn[$sn] = true;
            }
            $plan = $withPlan ? self::clipPlanWindows($e['planWindows'] ?? null, $fromS, $toS) : [];
            $actual = [];
            if ($aid > 0 && $pid > 0 && $actualTo > $fromS) {
                $actual = self::chargeSegments($this->DaySeries($aid, $pid, $fromS, min($actualTo, $toS)));
            }
            if ($plan === [] && $actual === []) {
                continue;
            }
            $label = trim((string) ($e['label'] ?? ($e['Caption'] ?? '')));
            if ($label === '' && (int) ($e['_instanceID'] ?? 0) > 0 && IPS_InstanceExists((int) $e['_instanceID'])) {
                $label = IPS_GetName((int) $e['_instanceID']);
            }
            $lanes[] = [
                'label'       => $label !== '' ? $label : NRGDASH_Text::t('Wallbox'),
                'plan'        => $plan,
                'actual'      => $actual,
                'calibrating' => array_key_exists('calibrating', $e) ? (bool) $e['calibrating'] : null,
                'maxPowerW'   => isset($e['measuredMaxPowerW']) && is_numeric($e['measuredMaxPowerW']) && (float) $e['measuredMaxPowerW'] > 0 ? (int) round((float) $e['measuredMaxPowerW']) : null,
            ];
        }
        return $lanes;
    }

    private function BuildDayPlan(): array
    {
        $out = ['hasEms' => false, 'slots' => [], 'pvForecast' => [], 'loadForecast' => []];

        $emsId = $this->EmsInstanceID();
        if ($emsId > 0 && function_exists('EMS_GetDayPlan')) {
            $plan = @EMS_GetDayPlan($emsId);
            if (is_array($plan) && isset($plan['slots']) && is_array($plan['slots'])) {
                $out['hasEms'] = true;
                // EMS_GetDayPlan Vertrag 1.3 (optional, EMS 0.75.6): ohne Plan nennt 'reason' den Grund im Klartext.
                // Aeltere EMS-Versionen liefern das Feld nicht - dann bleibt der pauschale Satz im Frontend.
                if (empty($plan['slots']) && isset($plan['reason']) && is_string($plan['reason']) && trim($plan['reason']) !== '') {
                    $out['planReason'] = trim($plan['reason']);
                }
                // Selbstbeschreibender Umrechnungsfaktor statt einer hart codierten
                // Annahme (Lehre aus zwei aufeinanderfolgenden Skalierungsfehlern,
                // 20.08.2026 - einer bei uns, einer bei EMS selbst, beide unbemerkt
                // bis zum Live-Diagramm): EMS 0.22.3 liefert zusaetzlich 'priceUnit'
                // ("ct/kWh" oder "EUR/kWh"), genau fuer diesen Fall. Fehlt das Feld
                // (aeltere EMS-Version), bleibt ct/kWh die dokumentierte Default-
                // Annahme des urspruenglichen Vertrags.
                $priceUnit = (string) ($plan['priceUnit'] ?? 'ct/kWh');
                $priceFactor = (stripos($priceUnit, 'eur') !== false) ? 100.0 : 1.0;
                foreach ($plan['slots'] as $slot) {
                    $out['slots'][] = [
                        'time'  => (int) ($slot['time'] ?? 0) * 1000,
                        'op'    => (int) ($slot['op'] ?? 0),
                        'power' => (int) ($slot['power'] ?? 0),
                        'reason' => (string) ($slot['reason'] ?? ''),
                        'price' => isset($slot['price']) && $slot['price'] !== null ? round((float) $slot['price'] * $priceFactor, 2) : null,
                        'soc'   => isset($slot['soc']) && $slot['soc'] !== null ? (float) $slot['soc'] : null,
                        // EMS_GetDayPlan Vertrag 1.1 (optional): Schaltleistung + Modus-Text
                        'xsetW' => (int) ($slot['xsetW'] ?? 0),
                        'gwModeLabel' => (string) ($slot['gwModeLabel'] ?? ''),
                        // Restwert der Batterieenergie (EMS 0.60.0, GetDayPlan 1.2, optional): ct/kWh
                        'rw' => isset($slot['rw']) && $slot['rw'] !== null ? round((float) $slot['rw'], 1) : null,
                    ];
                }
            }
        }

        // EMS_GetDayPlan Vertrag 1.2 (optional): Ladefenster mit Ersparnis gegenueber dem
        // Durchschnittspreis. Fehlt das Feld (aelteres EMS), bleibt 'windows' leer.
        $out['windows'] = [];
        if ($emsId > 0 && isset($plan) && is_array($plan) && isset($plan['windows']) && is_array($plan['windows'])) {
            foreach ($plan['windows'] as $w) {
                $out['windows'][] = [
                    'start' => (int) ($w['start'] ?? 0) * 1000,
                    'end'   => (int) ($w['end'] ?? 0) * 1000,
                    'kWh'   => round((float) ($w['kWh'] ?? 0), 1),
                    'avgPriceCt' => round((float) ($w['avgPriceCt'] ?? 0), 2),
                    'referenceCt' => round((float) ($w['referenceCt'] ?? 0), 2),
                    'savingsEur' => round((float) ($w['savingsEur'] ?? 0), 2),
                ];
            }
        }
        $out['decision'] = $this->BuildDecisionFlags($emsId);
        // Ladefenster je Wallbox: heute und morgen (geplant) plus das bisher tatsaechlich Geladene aus dem Archiv
        $wbFrom = (int) strtotime('today 00:00:00');
        $out['wallboxes'] = $this->WallboxLanes($wbFrom, (int) strtotime('+2 day', $wbFrom), time(), true);

        $out['pvForecast'] = $this->ForecastSeries($this->PvfInstanceID(), 'PVF_GetForecast');
        $out['loadForecast'] = $this->ForecastSeries($this->LfcInstanceID(), 'LFC_GetForecast');

        // Vergangenheit als Ist statt als Prognose zeigen (Dietmar,
        // 24.08.2026: "wie wäre es, wenn man die Vergangenheit so
        // darstellen würde wie sie war und nicht mehr als Prognose?") -
        // die Prognose-Punkte VOR jetzt werden durch echte Archivwerte
        // ersetzt, NACH jetzt bleibt die Prognose stehen. Nur fuer den
        // Zeitraum vor jetzt sinnvoll (die Zukunft hat naturgemaess keine
        // Ist-Werte) - betrifft also praktisch nur den heutigen Tag.
        $now = time();
        $todayStart = strtotime('today 00:00:00');
        $aid = $this->ArchiveID();
        if ($aid > 0 && $now > $todayStart) {
            $pvID = $this->PvPowerID();
            $pvActual = $this->DaySeries($aid, $pvID, $todayStart, $now);
            $out['pvForecast'] = $this->SpliceActual($out['pvForecast'], $pvActual, $now * 1000);

            $batID = $this->BatPowerID();
            [$gridID, $gridSign] = $this->LiveGridPowerID();
            $loadActual = $this->ActualLoadSeries($aid, $pvID, $batID, $gridID, $gridSign, $todayStart, $now);
            $out['loadForecast'] = $this->SpliceActual($out['loadForecast'], $loadActual, $now * 1000);
        }

        return $out;
    }

    /**
     * Tagesplan-Rueckblick (Dietmar, 12.10.2026: "den Tagesplan auch fuer laenger
     * in die Vergangenheit sichtbar machen", 14 Tage, nur Ist): das EMS liefert
     * nur heute+morgen und behaelt keinen alten Plan - der Rueckblick wird aus
     * den Archiven rekonstruiert, im selben Format wie BuildDayPlan(), damit
     * der Reiter dieselbe Darstellung benutzt:
     *  - Betriebsart je Viertelstunde: archivierte EMS-Variable 'EMS_Mode'
     *    (dieselben op-Codes wie die Plan-Slots), Wert zur Slot-Mitte, davor
     *    letzter bekannter Wert; ohne Archivwert op=-1 ("unbekannt").
     *  - Strompreis: EMS_GetPurchasePriceHistory() (Bezugspreis brutto).
     *  - Batterie-SOC: archivierter Wert am Slot-ENDE (wie der Plan, der den
     *    SOC nach dem Slot liefert).
     *  - PV/Last: Archivleistung (wie die Vergangenheit des heutigen Tages).
     * Kein Plan, keine Ladefenster, keine Entscheidungs-Flags.
     */
    private function BuildPastDayPlan(int $offset): array
    {
        $out = ['hasEms' => false, 'slots' => [], 'pvForecast' => [], 'loadForecast' => [],
                'windows' => [], 'decision' => null, 'history' => true, 'wallboxes' => []];
        $emsId = $this->EmsInstanceID();
        $aid = $this->ArchiveID();
        if ($emsId <= 0 || $aid <= 0) {
            return $out;
        }
        $out['hasEms'] = true;
        $dayStart = (int) strtotime('today ' . $offset . ' days');
        $dayEnd = (int) strtotime('+1 day', $dayStart);
        // Ladefenster je Wallbox: im Rueckblick nur das tatsaechlich Geladene (aus dem Archiv)
        $out['wallboxes'] = $this->WallboxLanes($dayStart, $dayEnd, $dayEnd, false);

        // Betriebsart-Verlauf (Aenderungen), aufsteigend
        $modeVar = (int) @IPS_GetObjectIDByIdent('EMS_Mode', $emsId);
        $modes = [];
        if ($modeVar > 0 && @AC_GetLoggingStatus($aid, $modeVar)) {
            $rows = @AC_GetLoggedValues($aid, $modeVar, $dayStart - 86400, $dayEnd, 0);
            if (is_array($rows)) {
                usort($rows, static fn($a, $b) => (int) $a['TimeStamp'] <=> (int) $b['TimeStamp']);
                foreach ($rows as $r) {
                    $modes[] = [(int) $r['TimeStamp'], (int) round((float) $r['Value'])];
                }
            }
        }

        // Preise je Viertelstunde
        $prices = [];
        if (function_exists('EMS_GetPurchasePriceHistory')) {
            $hist = @EMS_GetPurchasePriceHistory($emsId, $dayStart, $dayEnd);
            if (is_array($hist) && isset($hist['slots']) && is_array($hist['slots'])) {
                foreach ($hist['slots'] as $sl) {
                    if (isset($sl['start']) && array_key_exists('priceCt', $sl) && $sl['priceCt'] !== null) {
                        $prices[(int) $sl['start']] = round((float) $sl['priceCt'], 2);
                    }
                }
            }
        }

        // SOC (5-Minuten-Mittel), aufsteigend
        $soc = $this->DaySeries($aid, $this->SocID(), $dayStart, $dayEnd);

        $mi = 0; $lastMode = null; $si = 0; $lastSoc = null;
        for ($t = $dayStart; $t < $dayEnd; $t += 900) {
            $mid = $t + 450;
            while ($mi < count($modes) && $modes[$mi][0] <= $mid) { $lastMode = $modes[$mi][1]; $mi++; }
            $slotEnd = min($t + 900, $dayEnd);
            while ($si < count($soc) && (int) ($soc[$si][0] / 1000) <= $slotEnd) { $lastSoc = (float) $soc[$si][1]; $si++; }
            $out['slots'][] = [
                'time'  => $t * 1000,
                'op'    => $lastMode !== null ? $lastMode : -1,
                'power' => 0,
                'reason' => NRGDASH_Text::t('Retrospective'),
                'price' => $prices[$t] ?? null,
                'soc'   => $lastSoc,
                'xsetW' => 0,
                'gwModeLabel' => '',
                'rw'    => null,
            ];
        }

        $out['ampel'] = $this->AmpelForPastDay($dayStart, $dayEnd);
        $out['pvForecast'] = $this->DaySeries($aid, $this->PvPowerID(), $dayStart, $dayEnd);
        [$gridID, $gridSign] = $this->LiveGridPowerID();
        $out['loadForecast'] = $this->ActualLoadSeries($aid, $this->PvPowerID(), $this->BatPowerID(), $gridID, $gridSign, $dayStart, $dayEnd);
        return $out;
    }

    /**
     * Ersetzt in einer Prognose-Zeitreihe alle Punkte VOR $cutoffMs durch
     * $actual (Archivwerte), Punkte ab $cutoffMs bleiben unveraendert
     * Prognose - siehe BuildDayPlan(). Bewusst reine Punktkonkatenation
     * statt Interpolation/Resampling: PV-/Lastprognose sind stuendlich,
     * Ist-Werte 5-minuetig - ein Liniendiagramm verbindet unterschiedlich
     * dichte Abschnitte ohne weiteres Zutun sauber.
     */
    private function SpliceActual(array $forecast, array $actual, int $cutoffMs): array
    {
        if (count($actual) === 0) {
            return $forecast;
        }
        $future = array_values(array_filter($forecast, function ($p) use ($cutoffMs) {
            return $p[0] >= $cutoffMs;
        }));
        return array_merge($actual, $future);
    }

    /**
     * Tatsaechlicher Lastverlauf (Ist) aus PV/Batterie/Netz-Leistung
     * abgeleitet - dieselbe Aufteilungsformel wie DayBalanceCurve()
     * ("pvToLoad + Batterieentladung + Netzbezug"), hier aber als EINE
     * Last-Zeitreihe statt vier getrennter Kurven, fuer den Tagesplan-
     * Reiter (siehe SpliceActual()). Bewusst eigenstaendig statt
     * DayBalanceCurve() mitzubenutzen - andere Rueckgabeform, und
     * DayBalanceCurve() bleibt unangetastet, um dessen bestehendes
     * Verhalten nicht versehentlich zu veraendern.
     */
    private function ActualLoadSeries(int $aid, int $pvID, int $batID, int $gridID, int $gridSign, int $start, int $end): array
    {
        $pvPts = $this->DaySeries($aid, $pvID, $start, $end);
        $batPts = $this->DaySeries($aid, $batID, $start, $end);
        $gridPts = $this->DaySeries($aid, $gridID, $start, $end);

        $byTs = [];
        foreach ($pvPts as $p) { $byTs[$p[0]]['pv'] = $p[1]; }
        foreach ($batPts as $p) { $byTs[$p[0]]['bat'] = $p[1]; }
        foreach ($gridPts as $p) { $byTs[$p[0]]['grid'] = $p[1] * $gridSign; }
        ksort($byTs);

        $out = [];
        foreach ($byTs as $ts => $v) {
            $pv = max(0.0, (float) ($v['pv'] ?? 0));
            $bat = (float) ($v['bat'] ?? 0);
            $grid = (float) ($v['grid'] ?? 0);
            $batCh = max(0.0, -$bat);
            $batDis = max(0.0, $bat);
            $gridImp = max(0.0, -$grid);
            $gridExp = max(0.0, $grid);
            // Wie DayBalanceCurve(): Was die PV nach der Einspeisung noch hat, lädt zuerst die Batterie, der Rest der
            // Ladung ist Netzladung und gehört NICHT zur Last (sonst zeigt die Last-Linie in Netzlade-Fenstern die
            // Ladeleistung der Batterie mit, z. B. ~24 kW). Einspeisung über die PV hinaus kommt aus der Batterie.
            $batChPv = min($batCh, max(0.0, $pv - $gridExp));
            $netzladung = min(max(0.0, $batCh - $batChPv), $gridImp);
            $batChPv = $batCh - $netzladung;
            $batToGrid = min($batDis, max(0.0, $gridExp - $pv));
            $gridExpPv = $gridExp - $batToGrid;
            $pvToLoad = max(0.0, $pv - $gridExpPv - $batChPv);
            $out[] = [$ts, round($pvToLoad + ($batDis - $batToGrid) + ($gridImp - $netzladung), 0)];
        }
        return $out;
    }

    /**
     * Heute+morgen aus GetForecast(0)/GetForecast(1) zu EINER [[tsMs,W],...]-
     * Zeitreihe zusammengefuegt - gleiches Vertragsformat bei PVF und LFC
     * ('resolution' als "<n>min"-String, 'mean' je Slot in W).
     */
    /**
     * PV-Prognose (heute+morgen) fuer die Sonnen-Tattoos, mit 15-Minuten-
     * Attribut-Cache: der Haupt-Payload wird alle 5 Minuten gebaut, und
     * PVF_GetForecast() gehoert laut der Tagesplan-Lazy-Load-Begruendung
     * (21.08.2026, "Laden benoetigt sehr lange") nicht in jeden eager-
     * Render - der Cache haelt die Prognose-Kopplung trotzdem aktuell
     * genug (die Prognose selbst aktualisiert sich nur stuendlich).
     */
    private function PvfSunForecast(): array
    {
        $pvf = $this->PvfInstanceID();
        if ($pvf <= 0 || !function_exists('PVF_GetForecast')) {
            return [];
        }
        // is_string()-Guard (31.08.2026, OCPPHub-Fund im Systemlog: "json_decode():
        // Argument #1 ($json) must be of type string, false given" genau in
        // dieser Funktion) - ReadAttributeString() sollte immer einen String
        // liefern, aber json_decode() reagiert auf jeden Nicht-String-Wert
        // mit einem Fatal Error statt eines harmlosen null - lieber hier
        // defensiv wie an jeder anderen Stelle dieser Datei (is_string()-
        // Muster) als der Ursache einzeln hinterherjagen.
        $raw = (string) $this->ReadAttributeString('PvfSunCache');
        $cache = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($cache) && (time() - (int) ($cache['ts'] ?? 0)) < 900 && is_array($cache['pts'] ?? null)) {
            return $cache['pts'];
        }
        $pts = $this->ForecastSeries($pvf, 'PVF_GetForecast');
        $this->WriteAttributeString('PvfSunCache', json_encode(['ts' => time(), 'pts' => $pts]));
        return $pts;
    }

    private function ForecastSeries(int $instanceId, string $function): array
    {
        if ($instanceId <= 0 || !function_exists($function)) {
            return [];
        }
        $pts = [];
        foreach ([0, 1] as $offset) {
            $fc = @$function($instanceId, $offset);
            if (!is_array($fc) || !isset($fc['mean']) || !is_array($fc['mean'])) {
                continue;
            }
            $slotMin = (int) (rtrim((string) ($fc['resolution'] ?? '60min'), 'min') ?: 60);
            $slotSec = max(1, $slotMin) * 60;
            $dayStart = strtotime('today +' . $offset . ' days');
            foreach ($fc['mean'] as $i => $w) {
                $pts[] = [($dayStart + $i * $slotSec) * 1000, (float) $w];
            }
        }
        return $pts;
    }

    // Feste Knotenfarben, 1:1 aus InverterHubEnergy::COL_* uebernommen (deren
    // Sankey-Vorlage, mit denen abgestimmt) - Konsistenz, falls Dietmar die
    // Kachel je wieder nebeneinander sieht.
    private const COL_SOLAR = '#F2C230';
    private const COL_BAT   = '#5FCB6B';
    private const COL_GRID  = '#4AA3E0';
    private const COL_LOAD  = '#E8823C';

    // 1:1 aus InverterHubEnergy::CONSUMER_TYPES uebernommen (nur die Farben -
    // die Bezeichnung liefert MHUB_GetFunctions() bereits als eigenes Feld
    // "label", die muss hier nicht dupliziert werden).
    private const CONSUMER_COLORS = [
        'wallbox' => '#9575CD', 'heatpump' => '#FF7A18', 'ac' => '#26C6DA', 'aircon' => '#26C6DA',
        'poolheat' => '#FF8A50', 'poolpump' => '#26A69A', 'sauna' => '#F4511E', 'boiler' => '#FFA726',
        'dryer' => '#78909C', 'washer' => '#4DD0E1', 'dishwasher' => '#4DB6AC', 'oven' => '#EF6C00',
        'stove' => '#E64A19', 'fridge' => '#4FC3F7', 'kitchen' => '#FFB74D', 'heater' => '#FF7043',
        'vent' => '#80DEEA', 'light' => '#FFD54F', 'it' => '#7986CB', 'workshop' => '#8D6E63',
        'garage' => '#B39DDB', 'other' => '#90A4AE',
    ];

    /**
     * Alle Zuordnungen aller MeterHub-Instanzen, flach - "grid"/"house"
     * gesondert behandelt (s. EnergyFlow()), alles andere ist ein
     * generischer Verbraucher. Bevorzugt eine "billing"-Zuordnung, wo
     * mehrere Instanzen dieselbe Funktion melden (z.B. zwei Netzzaehler,
     * Inexogy=billing vs. PAC2200=auxiliary - live an Dietmars Anlage
     * bestaetigt, 29.07.2026).
     */
    /**
     * Netz-Quelle fuer die HEUTIGE Ist-Kurve im Tagesplan (23.09.2026,
     * Dietmar-Fund: "seit wann wird im Tagesplan die ins Netz eingespeiste
     * Energie als Last dargestellt?") - Ursache war NICHT ein Vorzeichen-
     * fehler, sondern dass GridPowerID() (manuelle Verknuepfung, bei
     * Dietmar auf den abrechnungsgenauen, aber "latency":"delayed" Inexogy-
     * Zaehler gesetzt) fuer den TAGESPLAN verwendet wurde. Der Inexogy-
     * Zaehler stand an dem Tag durchgehend bei ~6,8 W fest (Verbindungs-
     * problem), waehrend der echte MeterHub-PAC2200 ("authority":
     * "auxiliary", "latency":"realtime") mehrere kW Einspeisung zeigte -
     * ohne funktionierenden Netzwert schrieb die Last-Formel den kompletten
     * PV-Ueberschuss faelschlich der Last zu, sobald die Batterie voll war.
     * Fuer die HEUTIGE Ist-Kurve zaehlt Aktualitaet mehr als Abrechnungs-
     * genauigkeit - deshalb hier bewusst NICHT BestAssignment() (bevorzugt
     * "billing"), sondern das Gegenteil: der erste "grid"-Zuordnung MIT
     * authority !== 'billing' (typischerweise der Echtzeit-Zaehler), erst
     * wenn keine solche existiert, Ruecksprung auf GridPowerID() (das
     * bisherige Verhalten, z.B. Inexogy). Andere Stellen (Bilanz-Charts
     * etc.), die weiterhin bewusst die abrechnungsgenaue Quelle wollen,
     * bleiben unveraendert bei GridPowerID()/BestAssignment().
     */
    private function LiveGridPowerID(): array
    {
        foreach ($this->MeterHubAssignments() as $a) {
            if (($a['function'] ?? '') !== 'grid' || ($a['authority'] ?? '') === 'billing') {
                continue;
            }
            $vid = (int) ($a['powerID'] ?? 0);
            if ($vid > 0 && IPS_VariableExists($vid)) {
                return [$vid, $this->GridPowerSign($vid)];
            }
        }
        $vid = $this->GridPowerID();
        return [$vid, $this->GridPowerSign($vid)];
    }

    private function MeterHubAssignments(): array
    {
        $ids = @IPS_GetInstanceListByModuleID(self::METERHUB_GUID);
        if (!is_array($ids)) {
            return [];
        }
        $out = [];
        foreach ($ids as $id) {
            if (!function_exists('MHUB_GetFunctions')) {
                break;
            }
            // MHUB_GetFunctions() liefert laut eigenem Vertrag (MeterHub/
            // CLAUDE.md: "liefert Modus, Zuordnungen und Variablen-IDs als
            // JSON") einen JSON-STRING, anders als IHUB_GetFunctions()
            // (liefert bereits ein natives PHP-Array) - der fehlende
            // json_decode() hier liess is_array($f) IMMER fehlschlagen,
            // MeterHubAssignments() also STETS leer zurueckgeben. Fund der
            // MeterHub-Sitzung, 23.08.2026 (urspruenglich beim Nachgehen
            // eines Netzbezug/Einspeisung-Vorzeichenfehlers): betraf nicht
            // nur GridPowerSign(), sondern auch FlowComponents()/
            // DayBalanceCurve() - beide nutzten dadurch bislang NIE die
            // echten MeterHub-Zaehler/-Zuordnungen, sondern immer nur den
            // IHUB-Fallback.
            $raw = @MHUB_GetFunctions($id);
            $f = is_string($raw) ? json_decode($raw, true) : $raw;
            if (!is_array($f) || !isset($f['assignments']) || !is_array($f['assignments'])) {
                continue;
            }
            foreach ($f['assignments'] as $a) {
                $out[] = $a;
            }
        }
        return $out;
    }

    /**
     * Beste Zuordnung fuer eine Funktion (z.B. "grid") - "billing" schlaegt
     * "auxiliary", sonst die erste gefundene.
     */
    private function BestAssignment(array $assignments, string $function): ?array
    {
        $best = null;
        foreach ($assignments as $a) {
            if (($a['function'] ?? '') !== $function) {
                continue;
            }
            if ($best === null || ($a['authority'] ?? '') === 'billing') {
                $best = $a;
                if (($a['authority'] ?? '') === 'billing') {
                    break;
                }
            }
        }
        return $best;
    }

    /**
     * Zaehlerstand-Differenz ueber einen Zeitraum (Muster: InverterHubEnergy::
     * PeriodEnergy() - mit deren Sitzung abgestimmt, 29.07.2026, dieselbe
     * Reset-sichere Logik: negative Differenz = Zaehlerruecksetzung/
     * Ausreisser, dann null statt eines falschen Werts).
     */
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
            // 18.09.2026, Solarpark Albersboesch, identischer Fehler wie in
            // NRGDashboardTile::PeriodEnergyCounter() - siehe dort fuer den
            // vollen Befund) - die Suche ab Unix-Epoche 0 konnte einen viel
            // AELTEREN, unpassenden Archivpunkt als Referenz erwischen und
            // einen Fantasiewert erzeugen. Jetzt NUR innerhalb des
            // angefragten Tages gesucht, explizit chronologisch sortiert.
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
     * Bezugsenergie heute/laufender Monat/laufendes Jahr (kWh) fuer die
     * Legende im Strompreis-Reiter (Dietmar, 27.08.2026). Bevorzugt den
     * ECHTEN Zaehlerstand des Netzzaehlers (MeterHub-"grid"-Zuordnung,
     * energyImportID, reset-sicher via PeriodEnergyCounter()) - nur ohne
     * Zaehler faellt der TAGES-Wert auf die Leistungs-Integration zurueck
     * (PowerToEnergy); Monat/Jahr bleiben dann bewusst null statt einen
     * teuren Jahres-Archivdurchlauf ueber 5-Minuten-Aggregate zu machen.
     * Zeitgrenzen ueber strtotime() (DST-Regel, siehe CLAUDE.md).
     */
    private function GridEnergySummary(): ?array
    {
        return $this->GridEnergySummaryFor(strtotime('today'));
    }

    /**
     * Bezugsenergie Tag/Monat/Jahr BEZOGEN AUF den angezeigten Tag
     * (Dietmar, 28.08.2026: "diese Werte [sollten] für genau den
     * eingestellten Wert gelten. z.B. Erzeugung vom Monatsanfang bis
     * einschl. dem angezeigten Tag, analog dazu der Jahreswert") -
     * Monat/Jahr laufen also vom jeweiligen Periodenanfang bis zum ENDE
     * des angezeigten Tages (bzw. "jetzt" beim heutigen Tag), nicht
     * pauschal bis jetzt.
     */
    private function GridEnergySummaryFor(int $dayStart): ?array
    {
        $dayEnd = min(time(), strtotime('+1 day', $dayStart));
        if ($dayEnd > time() - 7200 || $dayEnd < strtotime('+1 day', $dayStart)) {
            return $this->GridEnergySummaryForUncached($dayStart);
        }
        $key = 'gsum_' . $dayStart;
        $hit = @json_decode((string) $this->GetBuffer($key), true);
        if (is_array($hit) && isset($hit['t']) && array_key_exists('d', $hit) && (time() - (int) $hit['t']) < 3600) {
            return $hit['d'];
        }
        $d = $this->GridEnergySummaryForUncached($dayStart);
        $this->SetBuffer($key, json_encode(['t' => time(), 'd' => $d]));
        return $d;
    }

    private function GridEnergySummaryForUncached(int $dayStart): ?array
    {
        $dayEnd     = min(time(), strtotime('+1 day', $dayStart));
        $monthStart = strtotime(date('Y-m-01 00:00:00', $dayStart));
        $yearStart  = strtotime(date('Y-01-01 00:00:00', $dayStart));

        $gridA = $this->BestAssignment($this->MeterHubAssignments(), 'grid');
        $impID = (int) ($gridA['energyImportID'] ?? 0);
        if ($impID > 0) {
            $day   = $this->PeriodEnergyCounter($impID, $dayStart, $dayEnd);
            $month = $this->PeriodEnergyCounter($impID, $monthStart, $dayEnd);
            $year  = $this->PeriodEnergyCounter($impID, $yearStart, $dayEnd);
            if ($day !== null || $month !== null || $year !== null) {
                return ['day' => $day, 'month' => $month, 'year' => $year];
            }
        }

        $gridID = $this->GridPowerID();
        if ($gridID <= 0) {
            return null;
        }
        // Kanonisch "+ = Einspeisung": Bezug ist der negative Anteil. Bei
        // MeterHub-Rohwerten ("+ = Bezug", GridPowerSign() == -1) entsprechend
        // der positive - deshalb -GridPowerSign() als PowerToEnergy-Vorzeichen.
        $day = $this->PowerToEnergy($gridID, $dayStart, $dayEnd, -$this->GridPowerSign($gridID));
        return ['day' => $day, 'month' => null, 'year' => null];
    }

    private function ArchiveValueAt(int $aid, int $vid, int $t): ?float
    {
        if ($t <= 0) {
            return null;
        }
        $r = @AC_GetLoggedValues($aid, $vid, 0, $t, 1);
        return (is_array($r) && count($r) > 0) ? (float) $r[0]['Value'] : null;
    }

    /**
     * Energie (kWh) aus einer reinen LEISTUNGS-Variable ueber einen
     * Zeitraum - InverterHub liefert fuer PV/Batterie nur Leistung, keinen
     * kumulativen Zaehler (IHUB_GetFunctions() hat pvPowerID/batPowerID,
     * keine *EnergyID). $sign: 1 = nur positive Werte aufsummieren
     * (Erzeugung/Entladung), -1 = nur negative (Ladung), Vorzeichen
     * kanonisch wie ueberall im Verbund ("+ Einspeisung"/"+ Entladen").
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
        // Store-Checkliste 9g (13.09.2026): AC_GetAggregatedValues bricht bei
        // haeufig schreibenden Variablen (Batterie!) mit "Zu viele Werte
        // (>50000)" ab, sobald die 5-Minuten-Stufe ueber mehr als ~1 Woche
        // am Stueck angefragt wird - die Energiebilanz zeigte dann still
        // 0 kWh Batterie. Deshalb: bis 2 Tage TAGEWEISE in 5-Minuten-
        // Aufloesung (genau), laengere Zeitraeume MONATSWEISE ueber die
        // Stundenstufe. Live gemessen 13.09.2026: 30 Tage tageweise in
        // 5-Minuten-Stufe kosten ~5 s JE Variable (die Bilanz braucht vier),
        // die Stundenstufe ueber ein Jahr ~0 s. Laden und Entladen innerhalb
        // derselben Stunde heben sich dabei auf - fuer Wochen-/Monats-/
        // Jahresbilanzen vertretbar. false wird nie still als "keine Daten"
        // gewertet.
        $long = strtotime('+2 day', $start) < $end;
        $level = $long ? self::AGG_HOUR : self::AGG_5MIN;
        $hours = $long ? 1.0 : 5.0 / 60.0;
        $kwh = 0.0;
        $pf = $this->PowerUnitFactor($vid);
        for ($from = $start; $from < $end; $from = $to) {
            $to = min($end, $long ? strtotime('+1 month', strtotime(date('Y-m-01', $from))) : strtotime('+1 day', strtotime('today', $from)));
            $data = @AC_GetAggregatedValues($aid, $vid, $level, $from, $to, 0);
            if (!is_array($data)) {
                $err = error_get_last();
                $this->SendDebug(__FUNCTION__, NRGDASH_Text::t('Archive query failed: variable #%d, %s–%s: %s',
                    $vid, date('d.m.Y H:i', $from), date('d.m.Y H:i', $to), (string) ($err['message'] ?? NRGDASH_Text::t('unknown'))), 0);
                // Rueckfall (15.11.2026): das Archiv liefert seit 13.10. teils keine Aggregate -> Tag fuer Tag aus den Rohwerten
                $raw = $this->PowerPartsFromRaw($aid, $vid, $from, $to, $pf);
                if ($raw === null) {
                    $this->LogMessage(NRGDASH_Text::t('Energy balance incomplete: archive query for variable #%d (%s–%s) failed', $vid, date('d.m.Y', $from), date('d.m.Y', $to)), KL_WARNING);
                    continue;
                }
                $kwh += ($sign > 0) ? $raw['pos'] : $raw['neg'];
                continue;
            }
            foreach ($data as $row) {
                $avg = (float) $row['Avg'] * $pf;
                if ($this->RowHasImplausiblePower($row, $pf)) {
                    $this->SendDebug(
                        __FUNCTION__,
                        NRGDASH_Text::t('Implausible archive value discarded: variable #%d, %s, max=%.0f W', $vid, date('d.m.Y H:i', (int) $row['TimeStamp']), (float) ($row['Max'] ?? 0) * $pf),
                        0
                    );
                    continue;
                }
                $part = ($sign > 0) ? max(0.0, $avg) : max(0.0, -$avg);
                $kwh += $part * $hours / 1000.0;
            }
        }
        return $kwh;
    }

    /**
     * Energie in kWh aus den Rohwerten, getrennt nach positiver ('pos') und negativer ('neg', als positive Zahl) Leistung.
     * Rueckfall fuer PowerToEnergy(), wenn das Archiv keine Aggregate liefert; tageweise, damit je Abfrage nur ein Tag
     * Rohwerte gelesen wird. Unplausible Messwerte zaehlen nicht. null, wenn gar keine Rohwerte lesbar sind.
     */
    private function PowerPartsFromRaw(int $aid, int $vid, int $from, int $to, float $pf): ?array
    {
        $pos = 0.0;
        $neg = 0.0;
        $any = false;
        for ($d = strtotime(date('Y-m-d 00:00:00', $from)); $d < $to; $d = strtotime('+1 day', $d)) {
            $dStart = max($d, $from);
            $dEnd = min(strtotime('+1 day', $d), $to);
            $raw = @AC_GetLoggedValues($aid, $vid, $dStart, $dEnd, 0);
            if (!is_array($raw)) {
                continue;
            }
            foreach ($raw as $r) {
                $w = (float) ($r['Value'] ?? 0) * $pf;
                if (!is_finite($w) || abs($w) > self::IMPLAUSIBLE_POWER_W) {
                    continue;
                }
                $t = max((float) $r['TimeStamp'], (float) $dStart);
                $len = min((float) $r['TimeStamp'] + (float) ($r['Duration'] ?? 0), (float) $dEnd) - $t;
                if ($len <= 0) {
                    continue;
                }
                $any = true;
                $kwh = $w * $len / 3600.0 / 1000.0;
                if ($kwh >= 0) {
                    $pos += $kwh;
                } else {
                    $neg += -$kwh;
                }
            }
        }
        return $any ? ['pos' => $pos, 'neg' => $neg] : null;
    }

    /**
     * Sankey-Energiebilanz fuer einen Zeitraum - EIGENE Berechnung (nicht
     * mehr ueber InverterHubEnergy, die Instanz hat Dietmar bewusst
     * geloescht, 29.07.2026: "moechte nicht so viele Instanzen verwalten").
     * Mit InverterHub UND MeterHub abgestimmt: Solar/Batterie kommen als
     * LEISTUNG von der InverterHub-Kerninstanz (IHUB_GetFunctions(), per
     * PowerToEnergy() aufintegriert), Netzbezug/-einspeisung und alle
     * Verbraucher als ECHTE Zaehlerstaende von MeterHub (PeriodEnergyCounter(),
     * Netz bevorzugt "billing"-Zuordnung - Inexogy vor PAC2200 an Dietmars
     * Anlage). "Hausverbrauch" ist bei ihm ein ECHTER MeterHub-Zaehler
     * (function 'house'), keine Ableitung aus PV+Batterie+Netz mehr noetig,
     * sofern vorhanden. Aufteilungsformel (PV/Batterie/Netz-Anteile je
     * Verbraucher) 1:1 aus InverterHubEnergy::ComputeFlow() uebernommen -
     * das ist reine Rechenlogik, keine Zaehlerfrage, bewusst unveraendert
     * gelassen, um keine neuen Fallstricke einzubauen.
     */
    /**
     * Kernberechnung (1:1 InverterHubEnergy::ComputeFlow()), aus EnergyFlow()
     * herausgezogen (30.07.2026) - fuer den neuen "Bilanz"-Reiter (Flaechen-/
     * Balkendiagramm nach Dietmars SEMS-Vorbild) OHNE die Sankey-Knoten/
     * Kanten gebraucht, nur die fuenf benannten Groessen selbst. EnergyFlow()
     * (Sankey) und BalanceTotals() (Bilanz) rufen beide dieselbe Funktion,
     * damit die Zahlen zwischen beiden Ansichten nie auseinanderlaufen.
     */
    private function FlowComponents(int $start, int $end): array
    {
        $ihub = $this->singleInverterHubID();
        $data = ($ihub > 0 && function_exists('IHUB_GetFunctions')) ? @IHUB_GetFunctions($ihub) : null;
        // PvPowerID()/BatPowerID() statt direkt IHUB_GetFunctions() - siehe
        // Kommentar in DayBalanceCurve() (Fund somm, 17.09.2026, identischer
        // Fehler hier: eine manuell gewaehlte PV-/Batterie-Variable wurde
        // ignoriert, Energiebilanz UND Bilanz-Reiter rechneten mit der
        // rohen InverterHub-Variable statt der explizit gewaehlten).
        $pvPowerID = $this->PvPowerID();
        $batPowerID = $this->BatPowerID();
        $ihubGridPowerID = is_array($data) ? (int) ($data['gridPowerID'] ?? 0) : 0;

        $solar = $this->PowerToEnergy($pvPowerID, $start, $end, 1);
        $batCh = $this->PowerToEnergy($batPowerID, $start, $end, -1);
        $batDis = $this->PowerToEnergy($batPowerID, $start, $end, 1);

        $assignments = $this->MeterHubAssignments();
        $gridA = $this->BestAssignment($assignments, 'grid');
        $houseA = $this->BestAssignment($assignments, 'house');

        if ($gridA !== null) {
            $gridImp = $this->PeriodEnergyCounter((int) ($gridA['energyImportID'] ?? 0), $start, $end);
            $gridExp = $this->PeriodEnergyCounter((int) ($gridA['energyExportID'] ?? 0), $start, $end);
        } else {
            // Kein MeterHub-Netzzaehler getaggt - Rueckfall auf InverterHubs
            // Netzleistung (Naeherung ueber Leistungsintegration statt
            // echtem Zaehlerstand).
            $gridImp = $this->PowerToEnergy($ihubGridPowerID, $start, $end, -1);
            $gridExp = $this->PowerToEnergy($ihubGridPowerID, $start, $end, 1);
        }
        $gridImp = max(0.0, (float) $gridImp);
        $gridExp = max(0.0, (float) $gridExp);

        $houseE = ($houseA !== null) ? $this->PeriodEnergyCounter((int) ($houseA['energyImportID'] ?? 0), $start, $end) : null;

        // Aufteilungsmodell (1:1 InverterHubEnergy::ComputeFlow()): Netz-
        // einspeisung und Batterie-Ladung stammen aus PV; der PV-Rest sowie
        // Batterie-Entladung und Netzbezug decken den Verbrauch.
        $pvToLoad = max(0.0, $solar - $gridExp - $batCh);
        $load = ($houseE !== null && $houseE > 0) ? (float) $houseE : ($pvToLoad + $batDis + $gridImp);

        return [
            'solar' => $solar, 'batCh' => $batCh, 'batDis' => $batDis,
            'gridImp' => $gridImp, 'gridExp' => $gridExp, 'pvToLoad' => $pvToLoad,
            'load' => $load, 'assignments' => $assignments,
        ];
    }

    /**
     * Fuenf benannte Bilanz-Groessen fuer einen Zeitraum (Muster: Dietmars
     * SEMS-Vorbild-Screenshots, 30.07.2026) - Netzbezug/Batterieentladung/
     * Direktverbrauch fuer den "Verbrauch"-Teil, Direktverbrauch/
     * Batterieladung/Netzeinspeisung fuer den "Erzeugung"-Teil (Direkt-
     * verbrauch kommt bewusst in beiden vor, wie im Vorbild - er ist
     * sowohl Verbrauchs- als auch Erzeugungsanteil).
     */
    private const BALANCE_KEYS = ['netzbezug', 'batterieentladung', 'direktverbrauch', 'batterieladung', 'netzeinspeisung', 'netzladung', 'batterieentladungNetz', 'batterieentladungPv', 'netzeinspeisungBatterie'];
    private const BALANCE_CACHE_MAX_DAYS = 800;
    private const BALANCE_CACHE_VERSION = 2;

    private function BalanceTotals(int $start, int $end): array
    {
        $sum = array_fill_keys(self::BALANCE_KEYS, 0.0);
        $cache = $this->BalanceCache();
        $now = time();
        $todo = [];       // abgeschlossene, noch nicht aufgeteilte Tage (Beginn => Ende)
        for ($d = (int) strtotime('midnight', $start); $d < $end; $d = (int) strtotime('+1 day', $d)) {
            $dEnd = (int) strtotime('+1 day', $d);
            $from = max($start, $d);
            $to = min($end, $dEnd);
            $key = date('Y-m-d', $d);
            if ($from === $d && $to === $dEnd && $dEnd <= $now) {
                if (isset($cache[$key]['t'])) {
                    $ct = $this->BalanceWithPvDischarge($cache[$key]['t']);
                    foreach (self::BALANCE_KEYS as $k) { $sum[$k] += (float) ($ct[$k] ?? 0); }
                } else {
                    $todo[$d] = $dEnd;
                }
            } else {
                // angebrochener Tag (heute) oder Teilzeitraum: direkt simulieren, nicht zwischenspeichern
                $sim = $this->BalanceSimulate($from, $to, $this->BalanceDayStartState($d, 3), false);
                foreach (self::BALANCE_KEYS as $k) { $sum[$k] += (float) $sim['tot'][$k]; }
            }
        }
        // Neueste fehlende Tage zuerst aufteilen, solange das Zeitbudget reicht; der Rest wird als zusammenhaengende Strecke ueber die
        // Zaehlerstaende gerechnet (ohne Herkunftstrennung) und der Timer BalanceBackfill holt ihn spaeter nach.
        krsort($todo);
        $budgetEnd = microtime(true) + 6.0;
        $approx = [];
        foreach ($todo as $d => $dEnd) {
            if (microtime(true) < $budgetEnd) {
                $r = $this->BalanceDayCompute($d, 3);
                foreach (self::BALANCE_KEYS as $k) { $sum[$k] += (float) $r['t'][$k]; }
            } else {
                $approx[$d] = $dEnd;
            }
        }
        ksort($approx);
        $approxDays = count($approx);
        $runStart = null; $runEnd = null;
        foreach ($approx as $d => $dEnd) {
            if ($runStart !== null && $d === $runEnd) {
                $runEnd = $dEnd;
                continue;
            }
            if ($runStart !== null) { $this->BalanceAddFlow($sum, $runStart, $runEnd); }
            $runStart = $d; $runEnd = $dEnd;
        }
        if ($runStart !== null) { $this->BalanceAddFlow($sum, $runStart, $runEnd); }
        $out = array_map(function ($v) { return round($v, 3); }, $sum);
        $out['approxDays'] = $approxDays;
        return $out;
    }

    /** Altes Rechenverfahren (Zaehlerstaende, ohne Herkunftstrennung) fuer noch nicht aufgeteilte Tage. */
    private function BalanceAddFlow(array &$sum, int $start, int $end): void
    {
        $c = $this->FlowComponents($start, $end);
        $sum['netzbezug'] += $c['gridImp'];
        $sum['batterieentladung'] += $c['batDis'];
        $sum['batterieentladungPv'] += $c['batDis'];
        $sum['direktverbrauch'] += $c['pvToLoad'];
        $sum['batterieladung'] += $c['batCh'];
        $sum['netzeinspeisung'] += $c['gridExp'];
    }

    /** Aeltere Cache-Eintraege kennen den PV-Anteil der Entladung nicht: Gesamt minus Netzanteil. */
    private function BalanceWithPvDischarge(array $t): array
    {
        if (!isset($t['batterieentladungPv'])) {
            $t['batterieentladungPv'] = max(0.0, (float) ($t['batterieentladung'] ?? 0) - (float) ($t['batterieentladungNetz'] ?? 0));
        }
        return $t;
    }

    private function BalanceCache(): array
    {
        $c = json_decode((string) $this->ReadAttributeString('BalanceDayCache'), true);
        if (!is_array($c)) {
            return [];
        }
        // Eintraege aelterer Rechenstaende (ohne Batterie-Einspeisung) werden verworfen und vom Timer neu berechnet
        return array_filter($c, function ($e) { return is_array($e) && (int) ($e['v'] ?? 0) === self::BALANCE_CACHE_VERSION; });
    }

    private function BalanceCacheStore(string $key, array $entry): void
    {
        $c = $this->BalanceCache();
        $c[$key] = $entry;
        if (count($c) > self::BALANCE_CACHE_MAX_DAYS) {
            ksort($c);
            $c = array_slice($c, count($c) - self::BALANCE_CACHE_MAX_DAYS, null, true);
        }
        $this->WriteAttributeString('BalanceDayCache', json_encode($c));
    }

    /** Mischzustand der Batterie zu Beginn des Tages: Ende des Vortags aus dem Cache, sonst bis zu $depth Tage zurueck nachgerechnet. */
    private function BalanceDayStartState(int $dayStart, int $depth): array
    {
        $prev = (int) strtotime('-1 day', $dayStart);
        $cache = $this->BalanceCache();
        $key = date('Y-m-d', $prev);
        if (isset($cache[$key]['E'], $cache[$key]['s'])) {
            return ['E' => (float) $cache[$key]['E'], 's' => (float) $cache[$key]['s']];
        }
        if ($depth > 0 && $dayStart > time() - 400 * 86400) {
            $r = $this->BalanceDayCompute($prev, $depth - 1);
            return ['E' => (float) $r['E'], 's' => (float) $r['s']];
        }
        // unbekannter Ausgangszustand: Batterie leer, Entladung darueber hinaus gilt als aus PV (wohlwollend, schwingt sich in 1 bis 2 Tagen ein)
        return ['E' => 0.0, 's' => 1.0];
    }

    /** Einen abgeschlossenen Tag simulieren (und zwischenspeichern). Rueckgabe ['t' => Summen, 'E' =>, 's' =>]. */
    private function BalanceDayCompute(int $dayStart, int $depth): array
    {
        $dayEnd = (int) strtotime('+1 day', $dayStart);
        $key = date('Y-m-d', $dayStart);
        $cache = $this->BalanceCache();
        if (isset($cache[$key]['t'])) {
            return ['t' => $this->BalanceWithPvDischarge($cache[$key]['t']) + array_fill_keys(self::BALANCE_KEYS, 0.0), 'E' => (float) ($cache[$key]['E'] ?? 0), 's' => (float) ($cache[$key]['s'] ?? 1)];
        }
        $sim = $this->BalanceSimulate($dayStart, $dayEnd, $this->BalanceDayStartState($dayStart, $depth), false);
        $t = array_map(function ($v) { return round($v, 3); }, $sim['tot']);
        $r = ['t' => $t, 'E' => round($sim['state']['E'], 3), 's' => round($sim['state']['s'], 4), 'v' => self::BALANCE_CACHE_VERSION];
        if ($dayEnd <= time()) {
            $this->BalanceCacheStore($key, $r);
        }
        return $r;
    }

    /** Timer: fehlende abgeschlossene Tage der letzten 400 Tage nachberechnen (neueste zuerst, wenige je Tick). */
    public function BalanceBackfill(): void
    {
        if (IPS_GetKernelRunlevel() !== KR_READY) {
            return;
        }
        $cache = $this->BalanceCache();
        $today = (int) strtotime('midnight');
        $done = 0;
        for ($k = 1; $k <= 400 && $done < 3; $k++) {
            $d = (int) strtotime('-' . $k . ' day', $today);
            if (isset($cache[date('Y-m-d', $d)]['t'])) {
                continue;
            }
            $this->BalanceDayCompute($d, 3);
            $done++;
        }
    }

    /**
     * Bilanz mit Herkunftstrennung in 5-Minuten-Schritten (31.10.2026, Dietmar: Netzladung darf weder Verbrauch noch Ertrag sein, die Autarkie
     * rechnet mit dem Mischverhältnis der Batterie). Je Schritt: PV deckt zuerst Einspeisung und Batterieladung, der Rest den Verbrauch; was die Batterie
     * darüber hinaus lädt, kommt aus dem Netz (Netzladung, höchstens der Netzbezug). Die Batterie ist ein Mischtopf mit PV-Anteil s: Ladung mischt ihn, Entladung
     * nimmt den Anteil s aus PV und den Rest aus Netzladung. Das Netz kommt vom echtzeitfähigen Zähler (nicht vom verzögert archivierenden Abrechnungszähler,
     * dessen Viertelstundenwerte am Intervallende gestempelt sind und die Kurve um ein Intervall verschieben).
     * Rueckgabe: ['curve' => Serien [ts, kW], 'tot' => kWh je BALANCE_KEYS, 'state' => ['E' =>, 's' =>]].
     */
    private function BalanceSimulate(int $start, int $end, array $state, bool $withCurve): array
    {
        $ihub = $this->singleInverterHubID();
        $data = ($ihub > 0 && function_exists('IHUB_GetFunctions')) ? @IHUB_GetFunctions($ihub) : null;
        $pvPowerID = $this->PvPowerID();
        $batPowerID = $this->BatPowerID();
        $ihubGridPowerID = is_array($data) ? (int) ($data['gridPowerID'] ?? 0) : 0;
        $gridPowerID = $this->BalanceGridPowerID($this->MeterHubAssignments(), $ihubGridPowerID);
        $gridSign = $this->GridPowerSign($gridPowerID);
        $capKwh = 0.0;
        $capID = is_array($data) ? (int) ($data['batteryCapacityID'] ?? 0) : 0;
        if ($capID > 0 && IPS_VariableExists($capID)) {
            $capKwh = (float) GetValue($capID);
            if ($capKwh > 1000.0) { $capKwh /= 1000.0; }   // Wh statt kWh
            if ($capKwh < 0.0) { $capKwh = 0.0; }
        }

        $socID = $this->SocID();
        $aid = $this->ArchiveID();
        $pvPts = ($aid > 0) ? $this->DaySeries($aid, $pvPowerID, $start, $end) : [];
        $batPts = ($aid > 0) ? $this->DaySeries($aid, $batPowerID, $start, $end) : [];
        $gridPts = ($aid > 0) ? $this->DaySeries($aid, $gridPowerID, $start, $end) : [];
        $socPts = ($aid > 0 && $socID > 0) ? $this->DaySeries($aid, $socID, $start, $end) : [];
        $byTs = [];
        foreach ($pvPts as $p) { $byTs[$p[0]]['pv'] = $p[1]; }
        foreach ($batPts as $p) { $byTs[$p[0]]['bat'] = $p[1]; }
        foreach ($gridPts as $p) { $byTs[$p[0]]['grid'] = $p[1] * $gridSign; }
        foreach ($socPts as $p) { $byTs[$p[0]]['soc'] = $p[1]; }
        ksort($byTs);
        // Ladestand am Beginn (nur bei Aenderung archiviert, daher letzter Wert VOR dem Zeitraum) und Kapazitaet: ohne Angabe vom InverterHub aus
        // zusammenhaengenden Lade-/Entladeabschnitten schaetzen (geflossene Energie / Aenderung des Ladestands), sonst den zuletzt gueltigen Wert nehmen.
        $lastSoc = ($aid > 0 && $socID > 0) ? $this->ArchiveValueAt($aid, $socID, $start) : null;
        if ($capKwh <= 0 && $lastSoc !== null) {
            $sumE = 0.0; $sumD = 0.0; $cur = $lastSoc; $runE = 0.0; $runSign = 0; $runS = $cur;
            $closeRun = function () use (&$sumE, &$sumD, &$cur, &$runE, &$runSign, &$runS) {
                if ($runSign !== 0 && $runS !== null && $cur !== null) {
                    $dS = abs($cur - $runS) / 100.0;
                    if (abs($runE) >= 1.0 && $dS >= 0.03) { $sumE += abs($runE); $sumD += $dS; }
                }
            };
            foreach ($byTs as $ts => $v) {
                if (isset($v['soc'])) { $cur = (float) $v['soc']; }
                $b = (float) ($v['bat'] ?? 0);
                $sg = $b < -100.0 ? -1 : ($b > 100.0 ? 1 : 0);
                if ($sg !== $runSign) { $closeRun(); $runSign = $sg; $runE = 0.0; $runS = $cur; }
                $runE += (-$b) * (5.0 / 60.0) / 1000.0;
            }
            $closeRun();
            if ($sumD > 0) {
                $est = $sumE / $sumD;
                if ($est >= 2.0 && $est <= 500.0) {
                    $capKwh = round($est, 1);
                    $this->WriteAttributeString('BalanceCapKwh', (string) $capKwh);
                }
            }
            if ($capKwh <= 0) {
                $capKwh = max(0.0, (float) $this->ReadAttributeString('BalanceCapKwh'));
            }
        }

        $E = max(0.0, (float) ($state['E'] ?? 0));
        $s = min(1.0, max(0.0, (float) ($state['s'] ?? 1)));
        $tot = array_fill_keys(self::BALANCE_KEYS, 0.0);
        $curve = array_fill_keys(['netzbezug', 'batterieentladungPv', 'batterieentladungNetz', 'direktverbrauch', 'batterieladung', 'netzeinspeisung', 'netzeinspeisungBatterie', 'netzladung', 'soc'], []);
        $dtH = 5.0 / 60.0;
        if ($capKwh > 0 && $lastSoc !== null) {
            $E = max(0.0, min($capKwh, $lastSoc / 100.0 * $capKwh));
        }
        foreach ($byTs as $ts => $v) {
            $pv = max(0.0, (float) ($v['pv'] ?? 0));
            $bat = (float) ($v['bat'] ?? 0);
            $grid = (float) ($v['grid'] ?? 0);
            $batCh = max(0.0, -$bat);
            $batDis = max(0.0, $bat);
            $gridImp = max(0.0, -$grid);
            $gridExp = max(0.0, $grid);
            // Was die PV nach der Einspeisung noch hat, lädt zuerst die Batterie; der Rest der Ladung ist Netzladung
            $batChPv = min($batCh, max(0.0, $pv - $gridExp));
            $netzladung = min(max(0.0, $batCh - $batChPv), $gridImp);
            $batChPv = $batCh - $netzladung;
            // Was ueber die PV hinaus ins Netz geht, kommt aus der Batterie (Dietmar 31.10.2026: Netzeinspeisung aus der Batterie); es zaehlt weder zum Verbrauch noch zum Ertrag
            $batToGrid = min($batDis, max(0.0, $gridExp - $pv));
            $gridExpPv = $gridExp - $batToGrid;
            $houseShare = $batDis > 0 ? ($batDis - $batToGrid) / $batDis : 0.0;
            $pvToLoad = max(0.0, $pv - $gridExpPv - $batChPv);
            $netzbezug = $gridImp - $netzladung;
            // Mischtopf der Batterie (kWh): erst Entladung, dann Ladung
            $eDis = $batDis * $dtH / 1000.0;
            $disGrid = 0.0;
            if ($eDis > 0) {
                $fromPool = min($eDis, $E);
                $disGrid = $fromPool * (1.0 - $s);
                $E -= $fromPool;
            }
            $eChPv = $batChPv * $dtH / 1000.0;
            $eChGrid = $netzladung * $dtH / 1000.0;
            if ($eChPv + $eChGrid > 0) {
                $newE = $E + $eChPv + $eChGrid;
                $s = ($E * $s + $eChPv) / $newE;
                $E = $capKwh > 0 ? min($newE, $capKwh) : $newE;
            }
            // Inhalt am echten Ladestand verankern (Herkunftsanteil s bleibt): ohne das laeuft der Topf durch Verluste und unbekannten Anfang davon
            if (isset($v['soc'])) { $lastSoc = (float) $v['soc']; }
            if ($capKwh > 0 && $lastSoc !== null) {
                $E = max(0.0, min($capKwh, $lastSoc / 100.0 * $capKwh));
            }
            $tot['netzbezug'] += $netzbezug * $dtH / 1000.0;
            // Entladung fuers Haus = Gesamtentladung ohne den Teil, der ins Netz geht; die Herkunft (PV/Netz) gilt anteilig fuer beide Teile
            $tot['batterieentladung'] += $eDis * $houseShare;
            $tot['direktverbrauch'] += $pvToLoad * $dtH / 1000.0;
            $tot['batterieladung'] += $eChPv;
            $tot['netzeinspeisung'] += $gridExpPv * $dtH / 1000.0;
            $tot['netzeinspeisungBatterie'] += $batToGrid * $dtH / 1000.0;
            $tot['netzladung'] += $eChGrid;
            $tot['batterieentladungNetz'] += $disGrid * $houseShare;
            $tot['batterieentladungPv'] += ($eDis - $disGrid) * $houseShare;
            if ($withCurve) {
                $curve['netzbezug'][] = [$ts, round($netzbezug / 1000.0, 3)];
                $curve['batterieentladungPv'][] = [$ts, round(($eDis - $disGrid) * $houseShare / $dtH, 3)];
                $curve['batterieentladungNetz'][] = [$ts, round($disGrid * $houseShare / $dtH, 3)];
                $curve['direktverbrauch'][] = [$ts, round($pvToLoad / 1000.0, 3)];
                $curve['batterieladung'][] = [$ts, round($batChPv / 1000.0, 3)];
                $curve['netzeinspeisung'][] = [$ts, round($gridExpPv / 1000.0, 3)];
                $curve['netzeinspeisungBatterie'][] = [$ts, round($batToGrid / 1000.0, 3)];
                // Ladestand der Batterie in % (letzter bekannter Wert, nur bei Aenderung archiviert), null solange unbekannt
                $curve['soc'][] = [$ts, $lastSoc === null ? null : round($lastSoc, 1)];
                $curve['netzladung'][] = [$ts, round($netzladung / 1000.0, 3)];
            }
        }
        return ['curve' => $curve, 'tot' => $tot, 'state' => ['E' => $E, 's' => $s]];
    }

    /** Netz-Leistungsvariable fuer die Bilanzkurve: bevorzugt der echtzeitfaehige Netzzaehler, sonst die bisherige Wahl. */
    private function BalanceGridPowerID(array $assignments, int $ihubGridPowerID): int
    {
        $best = null;
        foreach ($assignments as $a) {
            if (($a['function'] ?? '') !== 'grid' || (int) ($a['powerID'] ?? 0) <= 0 || ($a['latency'] ?? '') === 'delayed') {
                continue;
            }
            if ($best === null || ($a['authority'] ?? '') === 'billing') {
                $best = $a;
            }
        }
        if ($best !== null) {
            return (int) $best['powerID'];
        }
        $gridA = $this->BestAssignment($assignments, 'grid');
        $pid = (int) ($gridA['powerID'] ?? 0);
        return $pid > 0 ? $pid : $ihubGridPowerID;
    }

    private function EnergyFlow(int $start, int $end): ?array
    {
        // Abgeschlossene Tage (Ende > 2 h her) aendern sich nicht mehr:
        // 1 Stunde zwischenspeichern (Forum 25.11.2026: ~0,9 s je Tag).
        $closed = $end <= time() - 7200 && $end >= strtotime('+1 day', $start);
        if (!$closed) {
            return $this->EnergyFlowUncached($start, $end);
        }
        $key = 'flow_' . $start . '_' . $end;
        $hit = @json_decode((string) $this->GetBuffer($key), true);
        if (is_array($hit) && isset($hit['t']) && array_key_exists('d', $hit) && (time() - (int) $hit['t']) < 3600) {
            return $hit['d'];
        }
        $d = $this->EnergyFlowUncached($start, $end);
        $this->SetBuffer($key, json_encode(['t' => time(), 'd' => $d]));
        return $d;
    }

    private function EnergyFlowUncached(int $start, int $end): ?array
    {
        $c = $this->FlowComponents($start, $end);
        $solar = $c['solar']; $batCh = $c['batCh']; $batDis = $c['batDis'];
        $gridImp = $c['gridImp']; $gridExp = $c['gridExp']; $pvToLoad = $c['pvToLoad'];
        $load = $c['load']; $assignments = $c['assignments'];

        $consumers = [];
        $consSum = 0.0;
        foreach ($assignments as $a) {
            $fn = $a['function'] ?? '';
            if ($fn === '' || $fn === 'grid' || $fn === 'house' || $fn === 'pv' || $fn === 'battery') {
                continue;
            }
            $e = $this->PeriodEnergyCounter((int) ($a['energyImportID'] ?? 0), $start, $end);
            if ($e === null) {
                continue;
            }
            $e = max(0.0, (float) $e);
            $consumers[] = [
                'key' => 'c' . count($consumers),
                'label' => (string) ($a['label'] ?? $fn),
                'color' => self::CONSUMER_COLORS[$fn] ?? self::COL_LOAD,
                'val' => $e,
            ];
            $consSum += $e;
        }
        $rest = max(0.0, $load - $consSum);

        $nodes = [];
        $links = [];
        $batNode = ($batCh > 0 || $batDis > 0);

        if ($solar > 0) { $nodes[] = ['key' => 'solar', 'label' => NRGDASH_Text::t('Solar'), 'color' => self::COL_SOLAR, 'column' => 0]; }
        if ($gridImp > 0) { $nodes[] = ['key' => 'gridimp', 'label' => NRGDASH_Text::t('Grid import'), 'color' => self::COL_GRID, 'column' => 0]; }
        if ($batNode) { $nodes[] = ['key' => 'bat', 'label' => NRGDASH_Text::t('Battery'), 'color' => self::COL_BAT, 'column' => 1]; }
        foreach ($consumers as $c) {
            $nodes[] = ['key' => $c['key'], 'label' => $c['label'], 'color' => $c['color'], 'column' => 2];
        }
        if ($rest > 0) { $nodes[] = ['key' => 'rest', 'label' => ($consSum > 0 ? NRGDASH_Text::t('Other consumption') : NRGDASH_Text::t('House consumption')), 'color' => self::COL_LOAD, 'column' => 2]; }
        if ($gridExp > 0) { $nodes[] = ['key' => 'gridexp', 'label' => NRGDASH_Text::t('Grid feed-in'), 'color' => self::COL_GRID, 'column' => 2]; }

        $addLink = function ($from, $to, $val) use (&$links) {
            if ($val > 0.0001) {
                $links[] = ['from' => $from, 'to' => $to, 'value' => round($val, 3)];
            }
        };
        if ($solar > 0 && $batCh > 0) { $addLink('solar', 'bat', $batCh); }
        if ($solar > 0 && $gridExp > 0) { $addLink('solar', 'gridexp', $gridExp); }
        $sinkList = [];
        foreach ($consumers as $c) { $sinkList[$c['key']] = $c['val']; }
        if ($rest > 0) { $sinkList['rest'] = $rest; }
        if ($load > 0) {
            $fPv = $pvToLoad / $load;
            $fBat = $batDis / $load;
            $fGrid = $gridImp / $load;
            foreach ($sinkList as $k => $v) {
                if ($solar > 0 && $pvToLoad > 0) { $addLink('solar', $k, $v * $fPv); }
                if ($batNode && $batDis > 0) { $addLink('bat', $k, $v * $fBat); }
                if ($gridImp > 0) { $addLink('gridimp', $k, $v * $fGrid); }
            }
        }

        return [
            'contractVersion' => '1.0',
            'hasData' => (count($links) > 0),
            'totalIn' => round($solar + $gridImp, 2),
            'nodes' => $nodes,
            'links' => $links,
        ];
    }

    /**
     * Erwartungsmodell (kWp * PR je Generator) - 1:1 Muster aus
     * InverterHubMonitor::PvfModel(). Bewusst NIE PVF_GetForecast() (kann
     * einen ratenbegrenzten Wetter-API-Abruf auslösen) - die Diagnose
     * vergleicht gemessene Einstrahlung x Generatorparameter, nicht die
     * Wetterprognose (sonst würde ein Wetterfehler wie ein Anlagenfehler
     * aussehen, InverterHub/Prognose-Absprache 23.07.2026).
     */
    private function PvfModel(): ?array
    {
        $id = $this->PvfInstanceID();
        if ($id <= 0) {
            return null;
        }
        $rows = [];
        $pr = 0.0;
        if (function_exists('PVF_GetGenerators')) {
            $r = @PVF_GetGenerators($id);
            if (is_array($r) && isset($r['generators']) && is_array($r['generators'])) {
                $pr = (float) ($r['pr'] ?? 0);
                foreach ($r['generators'] as $g) {
                    // tilt/azimuth (23.09.2026, IncidenceAngleFactor()) - PVF_GetGenerators()
                    // liefert beides bereits (Vertrag: 'tilt'/'azimuth', siehe PVPrognose
                    // GetGenerators()), null wenn nicht gesetzt statt eines erfundenen
                    // Standardwerts (SUITE.md).
                    $rows[] = [
                        'kwp' => (float) ($g['kwp'] ?? 0), 'factor' => (float) ($g['factor'] ?? 1.0),
                        'tilt' => isset($g['tilt']) ? (float) $g['tilt'] : null,
                        'az'   => isset($g['azimuth']) ? (float) $g['azimuth'] : null,
                    ];
                }
            }
        }
        if (count($rows) === 0) {
            $cfg = @IPS_GetConfiguration($id);
            $cfg = is_string($cfg) ? json_decode($cfg, true) : null;
            if (is_array($cfg)) {
                $pr = (float) ($cfg['PVF_PR'] ?? 0);
                $list = json_decode($cfg['PVGenerators'] ?? '[]', true);
                if (is_array($list)) {
                    foreach ($list as $row) {
                        $rows[] = [
                            'kwp' => (float) ($row['kWp'] ?? 0), 'factor' => (float) ($row['Factor'] ?? 1.0),
                            'tilt' => isset($row['Tilt']) ? (float) $row['Tilt'] : null,
                            'az'   => isset($row['Azimuth']) ? (float) $row['Azimuth'] : null,
                        ];
                    }
                }
            }
        }
        if ($pr <= 0.0) {
            $pr = 0.85;
        }
        $totalKwp = 0.0;
        $generatorKwp = [];
        $generatorGeometry = [];
        foreach ($rows as $row) {
            if ($row['kwp'] > 0.0) {
                $eff = $row['kwp'] * (($row['factor'] > 0.0) ? $row['factor'] : 1.0);
                $totalKwp += $eff;
                $generatorKwp[] = $eff;
                $generatorGeometry[] = ['tilt' => $row['tilt'], 'az' => $row['az']];
            }
        }
        // generatorKwp additiv fuer die MPP-Tracker-Erwartungskurve (28.07.2026,
        // Dietmars Wunsch) - je Generator effektive kWp (kwp*factor), in der
        // Reihenfolge von PVF_GetGenerators(). Aendert nichts an pr/totalKwp,
        // die der Solar-Reiter bereits nutzt. generatorGeometry (23.09.2026)
        // parallel dazu, fuer die Einfallswinkel-Korrektur.
        return ($totalKwp > 0.0) ? ['pr' => $pr, 'totalKwp' => $totalKwp, 'generatorKwp' => $generatorKwp, 'generatorGeometry' => $generatorGeometry] : null;
    }

    /**
     * Koordinaten aus IP-Symcons eigener "Location Control"-Instanz (Kernel-
     * Systemstandort, JSON-Property "Location") - dieselbe Quelle, aus der
     * IPS selbst IsDayStart/IsDayEnd ableitet, keine eigene Konfiguration
     * noetig.
     */
    private function Coordinates(): ?array
    {
        $ids = @IPS_GetInstanceListByModuleID(self::LOCATION_GUID);
        if (!is_array($ids) || count($ids) === 0) {
            return null;
        }
        $raw = @IPS_GetProperty((int) $ids[0], 'Location');
        $loc = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($loc) || !isset($loc['latitude'], $loc['longitude'])) {
            return null;
        }
        return ['lat' => (float) $loc['latitude'], 'lon' => (float) $loc['longitude']];
    }

    /**
     * Sonnenaufgang−1h bis Sonnenuntergang+1h fuer den Tag von $dayStart, als
     * [startMs, endMs] fuers Diagramm "PV & Einstrahlung" (Dietmars Wunsch,
     * 27.07.2026 - die Nachtstunden ohne jede Erzeugung sollen nicht die
     * halbe Diagrammbreite einnehmen). PHP-Kernfunktion date_sun_info() statt
     * eigener Astronomie - liefert bereits Unix-Zeitstempel. Fallback: der
     * volle Kalendertag, falls kein Systemstandort konfiguriert ist oder der
     * Ort einen Polartag/-nacht hat (sunrise/sunset dann bool statt Zeit).
     */
    private function SunRange(int $dayStart): array
    {
        $dayEnd = strtotime('+1 day', $dayStart);
        $coords = $this->Coordinates();
        if ($coords === null) {
            return [$dayStart, $dayEnd];
        }
        $info = @date_sun_info($dayStart + 43200, $coords['lat'], $coords['lon']);
        if (!is_array($info) || !is_int($info['sunrise']) || !is_int($info['sunset'])) {
            return [$dayStart, $dayEnd];
        }
        return [$info['sunrise'] - self::SUN_MARGIN_SEC, $info['sunset'] + self::SUN_MARGIN_SEC];
    }

    private function ArchiveID(): int
    {
        $ids = @IPS_GetInstanceListByModuleID(self::ARCHIVE_GUID);
        return $ids[0] ?? 0;
    }

    /**
     * 5-Minuten-Zeitreihe (Mittelwert je Bucket) eines Tages, [[tsMs, W],...]
     * - Muster: InverterHubMonitor::DaySeries(). IMMER die 6-Argument-Form
     * von AC_GetAggregatedValues (Limit=0), sonst bricht der Aufruf.
     */
    private function DaySeries(int $aid, int $vid, int $start, int $end): array
    {
        if ($vid <= 0 || !IPS_VariableExists($vid) || !@AC_GetLoggingStatus($aid, $vid)) {
            return [];
        }
        $data = @AC_GetAggregatedValues($aid, $vid, self::AGG_5MIN, $start, $end, 0);
        if (!is_array($data)) {
            return [];
        }
        usort($data, function ($a, $b) { return (int) $a['TimeStamp'] <=> (int) $b['TimeStamp']; });
        $pts = [];
        $pf = $this->PowerUnitFactor($vid);
        foreach ($data as $row) {
            $w = (float) $row['Avg'] * $pf;
            if ($this->RowHasImplausiblePower($row, $pf)) {
                $this->SendDebug(
                    __FUNCTION__,
                    NRGDASH_Text::t('Implausible archive value discarded: variable #%d, %s, max=%.0f W', $vid, date('d.m.Y H:i', (int) $row['TimeStamp']), (float) ($row['Max'] ?? 0)),
                    0
                );
                continue;
            }
            $pts[] = [(int) $row['TimeStamp'] * 1000, round($w, 1)];
        }
        return $pts;
    }

    /**
     * Netzbezug in 15-Minuten-Balken (Muster: InverterHubMonitor::
     * SlotEnergyBars() - Netzbezug im Strompreis-Reiter, mit deren Sitzung
     * abgestimmt). $vid ist eine kanonische Netzleistungs-Variable
     * (GridPowerID/IHUB_GetFunctions()['gridPowerID'], "+ Einspeisung",
     * bereits MeterInvert-korrigiert bei der Quelle - siehe InverterHub-
     * CLAUDE.md, "MeterInvert/BatInvert gehoeren NUR nach module.php").
     * Bezug ist der negative Anteil: draw = max(0, -Avg). 15-Minuten-Raster
     * an der vollen Stunde ausgerichtet (900s), passend zu den ueblichen
     * Tibber/EnWG-Slotlaengen - je Bucket werden die enthaltenen 5-Minuten-
     * Mittelwerte zu kWh aufintegriert (Avg * 5/60 / 1000, negative Werte
     * (=Einspeisung) auf 0 geklemmt). $sign kanonisiert $vid auf "+ =
     * Einspeisung", siehe GridPowerSign() (Fund der MeterHub-Sitzung,
     * 23.08.2026: MeterHub-Netzleistung ist "+ = Bezug", das Gegenteil).
     */
    private function SlotEnergyBars(int $aid, int $vid, int $start, int $end, int $sign = 1): array
    {
        // Abgeschlossene Tage aendern sich nicht mehr - 1 h zwischenspeichern.
        if ($end > time() - 7200 || $end < strtotime('+1 day', $start)) {
            return $this->SlotEnergyBarsUncached($aid, $vid, $start, $end, $sign);
        }
        $key = 'slots_' . $vid . '_' . $sign . '_' . $start . '_' . $end;
        $hit = @json_decode((string) $this->GetBuffer($key), true);
        if (is_array($hit) && isset($hit['t'], $hit['d']) && (time() - (int) $hit['t']) < 3600) {
            return $hit['d'];
        }
        $d = $this->SlotEnergyBarsUncached($aid, $vid, $start, $end, $sign);
        $this->SetBuffer($key, json_encode(['t' => time(), 'd' => $d]));
        return $d;
    }

    private function SlotEnergyBarsUncached(int $aid, int $vid, int $start, int $end, int $sign = 1): array
    {
        if ($vid <= 0 || !IPS_VariableExists($vid) || !@AC_GetLoggingStatus($aid, $vid)) {
            return [];
        }
        $data = @AC_GetAggregatedValues($aid, $vid, self::AGG_5MIN, $start, $end, 0);
        if (!is_array($data)) {
            return [];
        }
        $buckets = [];
        $pf = $this->PowerUnitFactor($vid);
        foreach ($data as $row) {
            $ts = (int) $row['TimeStamp'];
            $bucketStart = $ts - ($ts % 900);
            $drawW = max(0.0, -$sign * (float) $row['Avg'] * $pf);
            $kwh = $drawW * (5.0 / 60.0) / 1000.0;
            $buckets[$bucketStart] = ($buckets[$bucketStart] ?? 0.0) + $kwh;
        }
        ksort($buckets);
        $out = [];
        foreach ($buckets as $bucketStart => $kwh) {
            // Zeitstempel der Slot-MITTE (bucketStart + 450s), nicht des
            // Slot-Anfangs - genau wie priceStepPoints()/PriceDaySlots()
            // fuers Frontend die Strompreis-Punkte zentriert. Highcharts
            // (und ECharts) zeichnen einen Balken standardmaessig zentriert
            // um seinen x-Wert - mit dem Slot-ANFANG als x wirkte der Balken
            // dadurch um eine halbe Viertelstunde nach frueh versetzt (live
            // gefunden, Dietmar 28.07.2026: "Netzbezug ist versetzt und wird
            // vom Cursor gefangen"). Mit der Slot-Mitte deckt sich der Balken
            // exakt mit dem echten 15-Minuten-Fenster UND liegt exakt auf
            // demselben Zeitstempel wie der zugehoerige Strompreis-Punkt -
            // das Frontend kann Kosten (Bezug x Preis) dadurch einfach ueber
            // gleiche x-Werte zuordnen.
            $out[] = [($bucketStart + 450) * 1000, round($kwh, 3)];
        }
        return $out;
    }

    /**
     * Hoechste Netzbezugsleistung (Ø je 15-Minuten-Slot, wie im "Ø kW"-
     * Anzeigemodus) im Kalendermonat, der $dayStart enthaelt - fuer die
     * gelbe Monats-Spitzenwert-Linie im Strompreis-Reiter (Dietmar,
     * 07.08.2026). ZWEISTUFIG statt eines einzelnen SlotEnergyBars()-Aufrufs
     * ueber den ganzen Monat: AC_GetAggregatedValues mit 5-Minuten-Aufloesung
     * ueber einen kompletten Monat (~30 Tage * 288 Zeilen) liefert schlicht
     * `false` statt Daten zurueck (Limit=0 bricht den Aufruf hier trotz
     * anderslautendem Kommentar bei SlotEnergyBars() - real gefunden,
     * 09.08.2026: die Linie blieb fuer August komplett aus). Erst per
     * Tagesaggregation (Min-Wert = staerkster Bezug des Tages) den
     * Spitzentag finden, dann NUR fuer diesen einen Tag die 15-Minuten-
     * Bucketing ueber SlotEnergyBars() - exakt dieselbe Rechnung wie vorher,
     * nur mit klein genug gehaltenen Einzelabfragen.
     * Rueckgabe null, wenn (noch) keine Daten im Monat vorliegen.
     */
    private function MonthlyPeakDraw(int $aid, int $vid, int $dayStart, int $sign = 1): ?array
    {
        // Je Monat identisch fuer alle Tage - 10 Minuten zwischenspeichern
        // (Forum 25.11.2026: ~1,5 s je Tag auf dem Raspberry Pi, 8x je Aufbau).
        $key = 'peak_' . $vid . '_' . $sign . '_' . date('Ym', $dayStart);
        $hit = @json_decode((string) $this->GetBuffer($key), true);
        if (is_array($hit) && isset($hit['t']) && array_key_exists('d', $hit) && (time() - (int) $hit['t']) < 600) {
            return $hit['d'];
        }
        $d = $this->MonthlyPeakDrawUncached($aid, $vid, $dayStart, $sign);
        $this->SetBuffer($key, json_encode(['t' => time(), 'd' => $d]));
        return $d;
    }

    private function MonthlyPeakDrawUncached(int $aid, int $vid, int $dayStart, int $sign = 1): ?array
    {
        if ($vid <= 0 || !IPS_VariableExists($vid) || !@AC_GetLoggingStatus($aid, $vid)) {
            return null;
        }
        $monthStart = strtotime(date('Y-m-01 00:00:00', $dayStart));
        $monthEnd = min(time(), strtotime('+1 month', $monthStart));
        if ($monthEnd <= $monthStart) {
            return null;
        }
        $dailyRows = @AC_GetAggregatedValues($aid, $vid, self::AGG_DAY, $monthStart, $monthEnd, 0);
        if (!is_array($dailyRows) || count($dailyRows) === 0) {
            return null;
        }
        // Obergrenze je Tag = staerkster Rohwert des Tages (AGG_DAY-Min/-Max).
        // Der Rohwert-Extremwert sagt aber NICHT, an welchem Tag der hoechste
        // 15-Minuten-DURCHSCHNITT liegt: ein kurzer Ausreisser an einem Tag
        // (z.B. 05.10., 1,86 kW) schlug frueher den Tag mit dem eigentlich
        // hoechsten Slot (z.B. 06.10., 2,6 kW) - live gemeldet von Stefan
        // (somm), 06.10.2026: "es wird der falsche Max-kW-Wert angezeigt".
        // Der Rohwert ist eine echte Obergrenze fuer jeden Durchschnitt des
        // Tages, deshalb: Tage nach Obergrenze absteigend abarbeiten, je Tag den
        // besten Slot bestimmen und aufhoeren, sobald die naechste Obergrenze
        // den bisher besten Slot nicht mehr uebertreffen kann.
        $cands = [];
        $pf = $this->PowerUnitFactor($vid);
        foreach ($dailyRows as $row) {
            $extreme = ($sign > 0) ? ($row['Min'] ?? null) : ($row['Max'] ?? null);
            if ($extreme === null) {
                continue;
            }
            $upper = max(0.0, -$sign * (float) $extreme * $pf);
            if ($upper > 0.0) {
                $cands[] = [$upper, (int) $row['TimeStamp']];
            }
        }
        if (count($cands) === 0) {
            return null;
        }
        usort($cands, static fn($x, $y) => $y[0] <=> $x[0]);
        $best = null;
        foreach ($cands as [$upper, $dayTs]) {
            if ($best !== null && $upper <= $best[1] * 4000.0) {
                break;
            }
            $dayEnd = min($monthEnd, strtotime('+1 day', $dayTs));
            foreach ($this->SlotEnergyBars($aid, $vid, $dayTs, $dayEnd, $sign) as $b) {
                if ($best === null || $b[1] > $best[1]) {
                    $best = $b;
                }
            }
        }
        if ($best === null) {
            return null;
        }
        return [
            'kw' => round($best[1] * 4.0, 3),
            // Slot-MITTE in ms, identisch zur Konvention von gridDraw -
            // Frontend rechnet sich Slot-Start/-Ende (±450s) daraus zurueck.
            'ts' => $best[0],
        ];
    }

    /**
     * Tages-kWh je Kalendertag ueber die letzten SPAN_YEARS Jahre, als
     * ['Y-m-d' => kWh] - EIN Archivdurchlauf pro Serie (Muster:
     * InverterHubMonitor, "eine Tageswerte-Zeitreihe pro Serie über 5 Jahre
     * zurückgerechnet, ein Archivdurchlauf pro Serie, nicht pro Ansicht").
     * Woche/Monat/Jahr/Gesamt/Benutzerdefiniert werden daraus im Frontend
     * gruppiert, statt je Ansicht erneut das Archiv abzufragen.
     *
     * Alle unsere Quellen (PV-/Batterie-/MPPT-Leistung) sind reine
     * Leistungswerte, keine kumulativen Zaehler - anders als
     * InverterHubMonitors CATALOG-Werte gibt es bei uns aktuell keinen
     * energyImportID-Vertrag dafuer. Tages-kWh wird deshalb immer aus der
     * Leistung hochgerechnet (Avg * 24h / 1000), nicht aus einem
     * Zaehler-Zuwachs - das ist eine Naeherung (nimmt an, der Tagesmittel-
     * wert haette 24h angehalten), aber die einzige uns verfuegbare Methode.
     */
    private function DailyEnergyMap(int $aid, int $vid): array
    {
        // Zwischenspeicher (10 min): die Jahresabfrage ist auf kleinen Systemen
        // (Raspberry Pi) der teuerste Teil des Kachelaufbaus und wird je
        // Render mehrfach (PV, Akku, Einstrahlung, Straenge) gebraucht.
        $key = 'dem_' . $vid;
        $hit = @json_decode((string) $this->GetBuffer($key), true);
        if (is_array($hit) && isset($hit['t'], $hit['d']) && (time() - (int) $hit['t']) < 600) {
            return $hit['d'];
        }
        $data = $this->DailyEnergyMapUncached($aid, $vid);
        $this->SetBuffer($key, json_encode(['t' => time(), 'd' => $data]));
        return $data;
    }

    private function DailyEnergyMapUncached(int $aid, int $vid): array
    {
        if ($vid <= 0 || !IPS_VariableExists($vid) || !@AC_GetLoggingStatus($aid, $vid)) {
            return [];
        }
        $end = time();
        $start = strtotime('-' . self::SPAN_YEARS . ' years', $end);
        // mit Rueckfall (Monats-/Tageweise, Rohwerte): ein beschaedigter Tagessatz darf nicht ALLE Energieansichten leeren
        $data = $this->DayAggregatesResilient($aid, $vid, $start, $end);
        if (count($data) === 0) {
            return [];
        }
        $out = [];
        $pf = $this->PowerUnitFactor($vid);
        foreach ($data as $row) {
            $avg = (float) $row['Avg'] * $pf;
            if ($this->RowHasImplausiblePower($row, $pf)) {
                $fix = $this->DayKwhWithoutImplausible($aid, $vid, (int) $row['TimeStamp'], $pf);
                if ($fix === null) {
                    $this->SendDebug(
                        __FUNCTION__,
                        NRGDASH_Text::t('Implausible archive value discarded: variable #%d, %s, max=%.0f W', $vid, date('d.m.Y', (int) $row['TimeStamp']), (float) ($row['Max'] ?? 0) * $pf),
                        0
                    );
                    continue;
                }
                $this->SendDebug(
                    __FUNCTION__,
                    NRGDASH_Text::t('Implausible sample skipped, day recomputed from raw values: variable #%d, %s, %.2f kWh', $vid, date('d.m.Y', (int) $row['TimeStamp']), $fix),
                    0
                );
                $out[date('Y-m-d', (int) $row['TimeStamp'])] = round($fix, 2);
                continue;
            }
            $kwh = round($avg * 24.0 / 1000.0, 2);
            if (is_finite($kwh) && $kwh >= 0) {
                $out[date('Y-m-d', (int) $row['TimeStamp'])] = $kwh;
            }
        }
        return $out;
    }

    /**
     * Reiner Tages-Mittelwert (kein Energie-Hochrechnungs-Kunstgriff wie
     * DailyEnergyMap) - fuer nicht-energetische Groessen wie Temperatur,
     * die als Tagesdurchschnitt in die Energie-Ansichten einfliessen.
     */
    private function DailyAverageMap(int $aid, int $vid): array
    {
        if ($vid <= 0 || !IPS_VariableExists($vid) || !@AC_GetLoggingStatus($aid, $vid)) {
            return [];
        }
        $end = time();
        $start = strtotime('-' . self::SPAN_YEARS . ' years', $end);
        $data = @AC_GetAggregatedValues($aid, $vid, self::AGG_DAY, $start, $end, 0);
        if (!is_array($data)) {
            return [];
        }
        $out = [];
        foreach ($data as $row) {
            $out[date('Y-m-d', (int) $row['TimeStamp'])] = round((float) $row['Avg'], 2);
        }
        return $out;
    }

    public function GetVisualizationTile()
    {
        $html = NRGDASH_Text::kachelHtml((string) file_get_contents(__DIR__ . '/module.html'), self::TILE_TEXTS);
        // Fix (31.07.2026): ECharts (~618 KB) NICHT mehr einbetten - selbst
        // NUR bei gewaehlter ECharts-Engine hat das zusammen mit dem
        // restlichen Tage-Fenster-Payload (WINDOW_DAYS Tage x mehrere
        // Serien, inkl. des neuen Bilanz-Reiters) live "Output-Buffer
        // exceeds Limit (1048576 bytes)" ausgeloest. module.html laedt
        // ECharts jetzt per CDN nach (ensureECharts(), gleiches Muster wie
        // ensureHighcharts()) statt es einzubetten - Platzhalter bleibt
        // deshalb unbesetzt.
        $html = str_replace('/*__ECHARTS_JS__*/', '', $html);
        $html = str_replace('/*__REVIEW_JS__*/', (string) file_get_contents(__DIR__ . '/review.js'), $html);
        $first = $this->buildPayload();
        $first['seq'] = (int) $this->GetBuffer('PvSeq');
        $html .= '<script>handleMessage(' . json_encode($first) . ');</script>';
        return $html;
    }

    /** Timer (alle 5 Minuten): nur Geaendertes an die Kachel (Delta), nichts bei unveraendertem Stand. */
    public function Render(): void
    {
        $this->pvPush(false);
    }

    /** Felder eines Tages, die Punktlisten [Zeit, Wert] sind: davon geht nur der neue Schwanz ueber die Leitung. */
    private const PV_SERIES_FIELDS = ['pv', 'irr', 'expected', 'bat', 'soc', 'gridDraw'];

    /**
     * Paket an die Kachel (0.12.0, Auftrag EMS 17.11.2026: Symcon-Connect-Limit). Bis 0.11.9 ging alle 5 Minuten das komplette
     * Datenpaket (8-Tage-Fenster plus 5 Jahre Tages-kWh, rund 0,5 MB) an jeden offenen Client. Jetzt: der volle Satz nur bei
     * $force (Start, Konfigurationsaenderung, Nachforderung 'fullLoad'), sonst nur die Unterschiede zum zuletzt gesendeten Stand,
     * und gar nichts, wenn nichts anders ist. Jedes Paket traegt eine laufende Nummer 'seq'; passt sie beim Client nicht
     * nahtlos, fordert er den vollen Satz an. Alle Teile eines Deltas sind "ersetze durch den aktuellen Wert" (Punktlisten
     * ab einer Stelle), nicht "addiere": ein Client, der zwischendurch frisch geladen hat, bleibt dadurch konsistent.
     */
    private function pvPush(bool $force): void
    {
        $new = json_decode((string) json_encode($this->buildPayload($force)), true);
        $base = $this->pvBaseLoad();
        $seq = (int) $this->GetBuffer('PvSeq');
        $diff = null;
        if (!$force && is_array($base)) {
            $diff = $this->pvDiff($base, $new);
            if ($diff === null) {
                $this->pushStat('unchanged');
                return;
            }
        }
        $seq++;
        if (!is_array($diff)) {
            $send = $new;
            $send['seq'] = $seq;
            $json = (string) json_encode($send);
            $this->pushVisu($json, 'full');
            $this->SetBuffer('PvDeltaJson', '');
        } else {
            $diff['ok'] = true;
            $diff['type'] = 'delta';
            $diff['seq'] = $seq;
            $json = (string) json_encode($diff);
            $this->pushVisu($json, 'delta');
            $this->SetBuffer('PvDeltaJson', $json);
        }
        $this->pvBaseSave($new);
        $this->SetBuffer('PvSeq', (string) $seq);
    }

    /**
     * Delta-Basis im Instanz-Buffer (0.12.1): Symcon warnt bei Buffern ueber 256 kB bei JEDEM Schreiben ("Buffer is over 256kB").
     * Die Basis (rund 0,5 MB JSON) wird deshalb gzip-komprimiert und base64-kodiert abgelegt (Zahlenreihen schrumpfen auf etwa ein Achtel).
     */
    private function pvBaseSave(array $data): void
    {
        $json = (string) json_encode($data);
        if (function_exists('gzcompress')) {
            $z = @gzcompress($json, 6);
            if ($z !== false) {
                $json = 'z:' . base64_encode($z);
            }
        }
        $this->SetBuffer('PvBase', $json);
    }

    /** Gegenstueck zu pvBaseSave(); leer oder defekt = null (dann wird der volle Satz gesendet). */
    private function pvBaseLoad(): ?array
    {
        $raw = (string) $this->GetBuffer('PvBase');
        if ($raw === '') {
            return null;
        }
        if (strncmp($raw, 'z:', 2) === 0) {
            $bin = base64_decode(substr($raw, 2), true);
            $raw = ($bin === false || !function_exists('gzuncompress')) ? '' : (string) @gzuncompress($bin);
        }
        $d = json_decode($raw, true);
        return is_array($d) ? $d : null;
    }

    /** Unterschiede zum zuletzt gesendeten Paket, siehe libs/Delta.php (null = nichts anders, false = voller Satz noetig). */
    private function pvDiff(array $old, array $new)
    {
        return NRGDASH_Delta::diff($old, $new, self::PV_SERIES_FIELDS);
    }

    /**
     * Live-Nachforderung aus der Kachel (WebFront-Bruecke requestAction() im
     * Tile-JS, siehe module.html) - fuer den Energiebilanz-Reiter mit einem
     * ANDEREN Zeitraum als "Tag" (Woche/Monat/Jahr/Gesamt/Benutzerdefiniert):
     * das Tage-Fenster im Payload deckt nur WINDOW_DAYS Tage ab, ein Sankey
     * fuer z.B. "dieses Jahr" braucht einen frischen IHUBNRG_GetFlow()-Aufruf
     * mit den tatsaechlichen Periodengrenzen (Dietmars Wunsch, 28.07.2026:
     * Energiebilanz auch fuer Woche/Monat/Jahr/Gesamt/Benutzerdefiniert
     * auswaehlbar, nicht nur Tag). Ergebnis kommt asynchron per
     * UpdateVisualizationValue() zurueck, ohne die Kachel neu zu laden -
     * das Tile-JS erkennt den Typ 'flowUpdate' und rendert bei Bedarf neu.
     */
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
     * Daten fuer den Reiter "Rueckblick" (Vertrag EMS_GetPlanRecordingDays/EMS_GetPlanReview, ab EMS 0.120.0): Liste der
     * aufgezeichneten Tage und der gewuenschte Tag (leer oder unbekannt = der neueste). Rein lesend; ohne Daten sagt
     * 'message', was fehlt.
     */
    private function BuildReview(string $date): array
    {
        $ems = $this->EmsInstanceID();
        if ($ems <= 0 || !function_exists('EMS_GetPlanRecordingDays') || !function_exists('EMS_GetPlanReview')) {
            return ['days' => [], 'message' => NRGDASH_Text::t('The review needs NRG-Stack EMS from version 0.120.0.')];
        }
        $days = json_decode((string) @EMS_GetPlanRecordingDays($ems), true);
        if (!is_array($days) || count($days) === 0) {
            $on = (int) @IPS_GetProperty($ems, 'PLAN_Record_Days') > 0;
            return ['days' => [], 'message' => $on
                ? NRGDASH_Text::t('ℹ️ Recording is on, but there is no data yet. The first plan appears with the next calculation of the day plan (at the latest after 15 minutes).')
                : NRGDASH_Text::t('ℹ️ Recording is off. Switch it on in the EMS instance: section "📅 Planning", field "Record planning data", for example 90 days.')];
        }
        if (!in_array($date, $days, true)) {
            $date = (string) end($days);
        }
        $day = json_decode((string) @EMS_GetPlanReview($ems, $date));
        if (!is_object($day)) {
            return ['days' => $days, 'message' => NRGDASH_Text::t('⚠️ This day cannot be read.')];
        }
        return ['days' => $days, 'day' => $day];
    }

    public function RequestAction($Ident, $Value)
    {
        // Einfuehrungs-Tour bestaetigt: die Kachel meldet das ueber requestAction()
        // zurueck, nicht ueber den offenen WebHook (der kann abgeschaltet sein).
        if ($Ident === 'dismissTour') {
            $this->WriteAttributeBoolean('TourSeen', true);
            return;
        }
        // Der Client hat ein Delta verpasst (laufende Nummer passt nicht): voller Satz
        if ($Ident === 'fullLoad') {
            $this->pvPush(true);
            return;
        }
        // Doppelpfeil-Variable (siehe Create()) - Wert setzen, Kachel neu
        // rendern (Muster HeatSchema/Forecast::RequestAction()).
        if ($Ident === 'TabAnimation') {
            $this->SetValue('TabAnimation', (int) $Value);
            $this->pvPush(true);
            return;
        }
        if ($Ident === 'flowPeriod') {
            $req = json_decode((string) $Value, true);
            $start = (int) ($req['start'] ?? 0);
            $end = (int) ($req['end'] ?? 0);
            $flow = ($end > $start) ? $this->EnergyFlow($start, $end) : null;
            $this->PushMessage(json_encode([
                'ok'    => true,
                'type'  => 'flowUpdate',
                'start' => $start,
                'end'   => $end,
                'flow'  => $flow,
            ]));
            return;
        }
        if ($Ident === 'balancePeriod') {
            $req = json_decode((string) $Value, true);
            $key = (string) ($req['key'] ?? '');
            $result = $this->BuildBalancePeriod($req);
            $this->PushMessage(json_encode([
                'ok'      => true,
                'type'    => 'balanceUpdate',
                'key'     => $key,
                'balance' => $result,
            ]));
            return;
        }
        if ($Ident === 'yearCompare') {
            $this->PushMessage(json_encode([
                'ok'   => true,
                'type' => 'yearCompareUpdate',
                'data' => $this->BuildYearCompare(),
            ]));
            return;
        }
        if ($Ident === 'yearCompareConfig') {
            $req = json_decode((string) $Value, true);
            $cfg = $this->SaveYearCompareConfig(is_array($req) ? $req : []);
            $this->PushMessage(json_encode([
                'ok'   => true,
                'type' => 'yearCompareUpdate',
                'data' => $this->BuildYearCompare($cfg),
            ]));
            return;
        }
        if ($Ident === 'reviewLoad') {
            $q = json_decode((string) $Value, true);
            $p = $this->BuildReview(is_array($q) ? (string) ($q['date'] ?? '') : '');
            $p['token'] = is_array($q) ? substr((string) ($q['token'] ?? ''), 0, 40) : '';
            $this->PushMessage((string) json_encode(['ok' => true, 'type' => 'reviewUpdate'] + $p));
            return;
        }
        if ($Ident === 'dayPlanLoad') {
            $this->PushMessage(json_encode([
                'ok'      => true,
                'type'    => 'dayPlanUpdate',
                'dayPlan' => $this->BuildDayPlan(),
            ]));
            return;
        }
        if ($Ident === 'manualPlanLoad') {
            $this->PushMessage(json_encode(['ok' => true, 'type' => 'manualPlanUpdate', 'manual' => $this->BuildManualPlan()]));
            return;
        }
        if ($Ident === 'manualPlanSave') {
            // Nur vereinbarte Felder (EMS manualplan 1.0): revision + entries[{date,from,to,action,power}]. Der Plan wird
            // vollstaendig ersetzt; Pruefung, Ueberschneidungen und alles-oder-nichts liegen im EMS. Nur ueber requestAction,
            // nie ueber den offenen WebHook (siehe $allowed in ProcessHookData()).
            $req = json_decode((string) $Value, true);
            $emsId = $this->EmsInstanceID();
            $result = ['ok' => false, 'errors' => [['field' => '', 'message' => NRGDASH_Text::t('Not sent - EMS function not available (EMS too old?).')]]];
            if (is_array($req) && $emsId > 0 && function_exists('EMS_SetManualPlan') && isset($req['entries']) && is_array($req['entries'])) {
                $payload = ['entries' => []];
                if (isset($req['revision']) && is_scalar($req['revision'])) {
                    $payload['revision'] = (string) $req['revision'];
                }
                foreach ($req['entries'] as $e) {
                    if (!is_array($e)) {
                        continue;
                    }
                    $payload['entries'][] = [
                        'date'   => (string) ($e['date'] ?? ''),
                        'from'   => (string) ($e['from'] ?? ''),
                        'to'     => (string) ($e['to'] ?? ''),
                        'action' => (int) ($e['action'] ?? 0),
                        'power'  => (int) ($e['power'] ?? 0),
                    ];
                }
                try {
                    $r = @EMS_SetManualPlan($emsId, json_encode($payload));
                    if (is_string($r)) {
                        $r = json_decode($r, true);
                    }
                    $result = is_array($r) ? $r : $result;
                } catch (\Throwable $e) {
                    $result = ['ok' => false, 'errors' => [['field' => '', 'message' => NRGDASH_Text::t('Not sent - %s', $e->getMessage())]]];
                }
            }
            $this->PushMessage(json_encode(['ok' => true, 'type' => 'manualPlanSaved', 'result' => $result, 'manual' => $this->BuildManualPlan()]));
            return;
        }
        if ($Ident === 'dayPlanHistory') {
            $req = json_decode((string) $Value, true);
            $offset = max(-14, min(-1, (int) ($req['offset'] ?? -1)));
            $this->PushMessage(json_encode([
                'ok'      => true,
                'type'    => 'dayPlanHistoryUpdate',
                'offset'  => $offset,
                'dayPlan' => $this->BuildPastDayPlan($offset),
            ]));
            return;
        }
        if ($Ident === 'scenarioLoad') {
            $this->PushMessage(json_encode([
                'ok'        => true,
                'type'      => 'scenarioUpdate',
                'scenarios' => $this->BuildScenarios(),
            ]));
            return;
        }
        if ($Ident === 'stromgedachtLoad') {
            $this->PushMessage(json_encode([
                'ok'           => true,
                'type'         => 'stromgedachtUpdate',
                'stromgedacht' => $this->BuildStromGedacht(),
            ]));
            return;
        }
        if ($Ident === 'dayData') {
            // Einzelner Tag ausserhalb des eager mitgeschickten kleinen
            // Fensters (Dietmar, 23.08.2026: "in allen Reitern alle Tage
            // sehen", die Navigation soll nicht mehr an WINDOW_DAYS enden) -
            // gleiche Vorbereitung wie in buildPayload(), aber nur die
            // billigen Property-Lesungen, kein Archivzugriff bis BuildDayData().
            $req = json_decode((string) $Value, true);
            $k = (int) ($req['k'] ?? 0);
            $model = $this->PvfModel();
            $this->PushMessage(json_encode([
                'ok'   => true,
                'type' => 'dayDataUpdate',
                'k'    => $k,
                'day'  => $this->BuildDayData(
                    $k,
                    $this->ArchiveID(),
                    $this->PvPowerID(),
                    $this->readIntProperty('IrradianceID', 0),
                    $this->readIntProperty('TemperatureID', 0),
                    $this->readFloatProperty('TempCoeff', -0.40),
                    $this->BatPowerID(),
                    $this->SocID(),
                    $this->MpptPowerIDs(),
                    $model
                ),
            ]));
            return;
        }
        if ($Ident === 'yearCompareHistory') {
            $req = json_decode((string) $Value, true);
            $this->SaveManualHistory(is_array($req) ? $req : []);
            $this->PushMessage(json_encode([
                'ok'   => true,
                'type' => 'yearCompareUpdate',
                'data' => $this->BuildYearCompare(),
            ]));
            return;
        }
        throw new Exception('Invalid Ident: ' . $Ident);
    }

    /**
     * Neuer "Bilanz"-Reiter (Dietmar, 30.07.2026, nach SEMS-Vorbild-
     * Screenshots): eigener Reiter NEBEN dem bestehenden Sankey-
     * "Energiebilanz"-Reiter (Dietmars ausdrueckliche Entscheidung, Sankey
     * bleibt unangetastet). granularity 'day' liefert die 5-Minuten-Kurven
     * fuer das Flaechendiagramm, 'month'/'year'/'all' liefern je einen
     * Balken pro Tag/Monat/Jahr - IMMER ueber die feinste Einheit (ein
     * echter Kalendertag, per BalanceTotals() bei 5-Minuten-Aufloesung
     * berechnet) aufsummiert, damit Batterie-Ladung/-Entladung innerhalb
     * eines Tages nicht durch eine grobe Tagesmittelwert-Naeherung
     * gegeneinander wegfallen (dieselbe Falle, die PowerToEnergy() mit
     * sign=+-1 auf 5-Minuten-Basis genau vermeidet).
     */
    private function BuildBalancePeriod(array $req): array
    {
        $granularity = (string) ($req['granularity'] ?? 'day');
        $start = (int) ($req['start'] ?? 0);
        $end = (int) ($req['end'] ?? 0);
        if ($end <= $start) {
            return ['ok' => false];
        }

        if ($granularity === 'day') {
            $sim = $this->BalanceSimulate($start, $end, $this->BalanceDayStartState($start, 3), true);
            $totals = array_map(function ($v) { return round($v, 3); }, $sim['tot']);
            return ['ok' => true, 'granularity' => 'day', 'curve' => $sim['curve'], 'totals' => $totals];
        }

        // Balken-Granularitaet der FEINSTEN Bucket-Einheit passend zur
        // Ansicht gestaffelt (Monat->Tage, Jahr->Monate, Gesamt->Jahre) -
        // NICHT immer Tage ueber den ganzen Zeitraum: "Gesamt" liefert laut
        // flowPeriodBounds() den Bereich seit Unix-Epoche (1970) - das waeren
        // sonst tausende Tages-Einzelabfragen und ein Zeitueberschreitungs-
        // Risiko fuer einen einzelnen WebFront-Request. Jeder Bucket wird
        // trotzdem intern bei 5-Minuten-Aufloesung berechnet (BalanceTotals()
        // -> FlowComponents()), nur die Bucket-GRENZEN sind groeber.
        $bars = [];
        $guardMax = 400;
        if ($granularity === 'month') {
            $cursor = $start;
            while ($cursor < $end && $guardMax-- > 0) {
                $dayStart = strtotime('midnight', $cursor);
                $dayEnd = min($end, strtotime('+1 day', $dayStart));
                $t = $this->BalanceTotals($dayStart, $dayEnd);
                $t['id'] = date('Y-m-d', $dayStart);
                $t['label'] = date('j', $dayStart);
                $bars[] = $t;
                $cursor = $dayEnd;
            }
        } elseif ($granularity === 'year') {
            $cursor = $start;
            while ($cursor < $end && $guardMax-- > 0) {
                $monthStart = (int) mktime(0, 0, 0, (int) date('n', $cursor), 1, (int) date('Y', $cursor));
                $monthEnd = min($end, (int) strtotime('+1 month', $monthStart));
                $t = $this->BalanceTotals($monthStart, $monthEnd);
                $t['id'] = date('Y-m', $monthStart);
                $t['label'] = date('M', $monthStart);
                $bars[] = $t;
                $cursor = $monthEnd;
            }
        } else {
            // 'all'/Gesamt: auf SPAN_YEARS zurueckdatieren (Date(0)/1970 aus
            // flowPeriodBounds() waere sonst jahrzehntelang leer), ein
            // Balken je Kalenderjahr.
            $cursor = $start;
            $earliestUseful = strtotime('-' . self::SPAN_YEARS . ' years', time());
            if ($cursor < $earliestUseful) {
                $cursor = (int) mktime(0, 0, 0, 1, 1, (int) date('Y', $earliestUseful));
            }
            while ($cursor < $end && $guardMax-- > 0) {
                $yearNum = (int) date('Y', $cursor);
                $yearStart = (int) mktime(0, 0, 0, 1, 1, $yearNum);
                $yearEnd = min($end, (int) mktime(0, 0, 0, 1, 1, $yearNum + 1));
                $t = $this->BalanceTotals($yearStart, $yearEnd);
                $t['id'] = (string) $yearNum;
                $t['label'] = (string) $yearNum;
                $bars[] = $t;
                $cursor = $yearEnd;
            }
        }
        return ['ok' => true, 'granularity' => $granularity, 'bars' => $bars];
    }

    /** Farben der Bilanz je Serie: Schema, darueber die Einzelfarben aus dem Formular (-1 = Schema). */
    private function BalanceColors(): array
    {
        $scheme = $this->readIntProperty('BalanceColorScheme', 0);
        $colors = self::BALANCE_PALETTES[isset(self::BALANCE_PALETTES[$scheme]) ? $scheme : 0];
        foreach (self::BALANCE_COLOR_GROUPS as $prop => $series) {
            $v = $this->readIntProperty($prop, -1);
            if ($v >= 0) {
                foreach ($series as $k) {
                    $colors[$k] = sprintf('#%06X', $v & 0xFFFFFF);
                }
            }
        }
        return $colors;
    }

    /** Knopf "Farben der Bilanz zuruecksetzen": setzt die Felder im offenen Formular auf Standard (gilt nach "Uebernehmen"), keine Selbstpersistenz. */
    public function ResetBalanceColors(): string
    {
        $this->UpdateFormField('BalanceColorScheme', 'value', 0);
        foreach (array_keys(self::BALANCE_COLOR_GROUPS) as $prop) {
            $this->UpdateFormField($prop, 'value', -1);
        }
        return NRGDASH_Text::t('ℹ️ Balance colors reset to default. Click “Apply changes” below to save.');
    }

    private function ColorOrEmpty(int $v): string
    {
        if ($v < 0) {
            return '';
        }
        return sprintf('#%06X', $v);
    }

    private function FontStack(string $v): string
    {
        if ($v === '' || $v === self::DEF_FONT) {
            return '';
        }
        return $v;
    }

    /**
     * Alle Tagesserien fuer GENAU EINEN Tag (Ansicht "Tag (Verlauf)"),
     * $k Tage vor heute (negativ = in der Zukunft, aktuell nur $k=-1
     * "morgen" sinnvoll gefuellt - siehe PriceDaySlots()). Herausgeloest aus
     * buildPayload()'s ehemaliger Schleife (Dietmar, 23.08.2026: "warum
     * komme ich beim Strompreis nur bis zum 17.08.2026 zurueck? -
     * Prinzipiell moechte ich in allen Reitern alle Tage sehen") - vorher
     * war die Navigation durch das feste WINDOW_DAYS=8-Fenster gedeckelt,
     * das buildPayload() bei JEDEM Render()-Timer-Tick eager aufbaute. Jetzt
     * baut buildPayload() weiterhin ein kleines Fenster eager (fuer
     * verzoegerungsfreie Navigation der letzten paar Tage), alles darueber
     * hinaus holt RequestAction('dayData') einzeln, nach demselben Lazy-
     * Load-Muster wie dayPlanLoad/balancePeriod. Ein einzelner Tag ist immer
     * guenstig genug fuer eine Nachforderung (kein WINDOW_DAYS-Faktor mehr) -
     * die Navigation nach hinten ist dadurch unbegrenzt, nur durch
     * tatsaechlich vorhandene Archivdaten.
     */
    private function BuildDayData(
        int $k,
        int $aid,
        int $pvID,
        int $irrID,
        int $tempID,
        float $tc,
        int $batID,
        int $socID,
        array $mppt,
        ?array $model
    ): array {
        $todayStart = strtotime('today 00:00:00');
        // strtotime('-N day', ...) statt $todayStart - $k*86400: rechnet
        // ueber Kalendertage (respektiert Sommer-/Winterzeit), nicht ueber
        // eine feste Sekundenzahl - sonst landet $start ab dem naechsten
        // DST-Wechsel dauerhaft eine Stunde neben der echten Mitternacht
        // (Verbund-DST-Audit, 27.08.2026).
        $start = ($k > 0) ? strtotime('-' . $k . ' day', $todayStart) : $todayStart;
        $end   = min(time(), strtotime('+1 day', $start));
        // Ein Tag in der Zukunft (morgen) hat archivseitig grundsaetzlich
        // nichts zu bieten - $start läge dann NACH $end (min(time(),...)
        // bliebe bei "jetzt" haengen), das wuerde AC_GetAggregatedValues
        // mit vertauschten Grenzen aufrufen. Archivfelder bleiben dort
        // deshalb schlicht leer, nur PriceDaySlots() (siehe unten) deckt
        // auch morgen sinnvoll ab.
        $isFuture = $start > time();

        $tm = ['t0' => microtime(true)];
        $pv  = (!$isFuture && $aid > 0) ? $this->DaySeries($aid, $pvID, $start, $end) : [];
        $irr = (!$isFuture && $aid > 0) ? $this->DaySeries($aid, $irrID, $start, $end) : [];
        $temp = (!$isFuture && $aid > 0) ? $this->DaySeries($aid, $tempID, $start, $end) : [];
        $bat = (!$isFuture && $aid > 0) ? $this->DaySeries($aid, $batID, $start, $end) : [];
        // SOC-Rauschen glaetten (Muster: InverterHubMonitor::SmoothPoints,
        // Fenster 15) - nur fuer die eigene Anzeige, kein Diagnostik-Wert.
        $soc = (!$isFuture && $aid > 0) ? $this->SmoothPoints($this->DaySeries($aid, $socID, $start, $end), 15) : [];

        $mpptSeries = [];
        foreach ($mppt as $n => $vid) {
            $mpptSeries[$n] = (!$isFuture && $aid > 0) ? $this->DaySeries($aid, $vid, $start, $end) : [];
        }
        $tm['series'] = microtime(true);

        // Temperaturwerte je Zeitstempel zuordnen (gleiches 5-Minuten-
        // Raster wie Einstrahlung, daher per Zeitstempel-Map statt Index
        // koppelbar) - fuer beide Erwartungskurven unten (Gesamt UND je
        // MPP-Tracker-Strang) gemeinsam einmal aufgebaut.
        $tempByTs = [];
        foreach ($temp as $tp) { $tempByTs[$tp[0]] = $tp[1]; }

        $expected = [];
        if ($model !== null && count($irr) > 0) {
            // Muster: InverterHubMonitor - expectedW = Einstrahlung(W/m^2)
            // * totalKwp * PR. Der scheinbar fehlende Faktor 1000
            // (W/m^2 <-> kWp) kuerzt sich numerisch weg: kWp ist "kW bei
            // 1000 W/m^2 STC", 1 kWp entspricht also zahlenmaessig
            // 1000 W - beide Male /1000 bzw. *1000 heben sich auf.
            // Temperaturkorrektur (Fund der Prognose-Sitzung, 28.07.2026):
            // ohne Temperaturglied fehlt der Grossteil der ab Mittag
            // zunehmenden Abweichung nach oben - Zellen werden bei hoher
            // Einstrahlung deutlich waermer als die 25 C STC-Referenz und
            // liefern dadurch real weniger, als die reine Einstrahlungs-
            // Rechnung vorhersagt.
            // Einfallswinkel-Korrektur + GHI->POA-Transposition (23.09.2026,
            // Dietmar: "im Winter wird die Differenz groesser ... physikalisch
            // begruendet" + "der Einstrahlsensor ist horizontal ausgerichtet")
            // - ExpectedIrradianceWeightedKwp()/GhiToPoa() ersetzen die
            // bisherige Annahme, die horizontale Sensor-Messung entspraeche
            // direkt der Modul-Einstrahlung bei senkrechtem Lichteinfall.
            // $coords===null (kein Systemstandort) oder fehlende Neigung/
            // Ausrichtung lassen den Faktor unveraendert (kein Rueckschritt).
            $coords = $this->Coordinates();
            $irrHorizontal = (bool) $this->ReadPropertyBoolean('IrradianceHorizontal');
            foreach ($irr as $p) {
                $ta = $tempByTs[$p[0]] ?? null;
                $derate = ($ta !== null) ? $this->DerateFactor((float) $ta, (float) $p[1], $tc) : 1.0;
                $weighted = $this->ExpectedIrradianceWeightedKwp($model, $coords, (int) ($p[0] / 1000), (float) $p[1], $irrHorizontal);
                $expected[] = [$p[0], round($weighted * $model['pr'] * $derate, 0)];
            }
        }

        $tm['expected'] = microtime(true);
        $price = $this->PriceDaySlots($start);
        $tm['price'] = microtime(true);
        $spot = $this->SpotDaySlots($start);
        $tm['spot'] = microtime(true);
        // Sankey-Energiebilanz nur fuer den Zeitraum, der wirklich schon
        // vergangen ist ($end = min(jetzt, Tagesende), s.o.) - fuer den
        // Zukunftstag (morgen) gibt es hier naturgemaess nichts.
        $flow = (!$isFuture) ? $this->EnergyFlow($start, $end) : null;
        $tm['flow'] = microtime(true);
        // Netzbezug im Strompreis-Reiter (Dietmars Wunsch, 28.07.2026,
        // analog zu InverterHubMonitor) - 15-Minuten-Balken unter der
        // Preiskurve, gleicher $aid/$end wie die anderen Serien.
        // GridPowerSign() kanonisiert automatisch erkannte MeterHub-
        // Netzleistung ("+ = Bezug") auf unsere "+ = Einspeisung"-
        // Konvention (Fund der MeterHub-Sitzung, 23.08.2026).
        $gridID = $this->GridPowerID();
        $gridSign = $this->GridPowerSign($gridID);
        $gridDraw = (!$isFuture) ? $this->SlotEnergyBars($aid, $gridID, $start, $end, $gridSign) : [];
        // Monats-Spitzenwert der Netzbezugsleistung (Dietmar,
        // 07.08.2026) - je Tag identisch fuer alle Tage desselben
        // Monats, bewusst pro Tag mitgeschickt statt separat
        // nachgefordert (ein Archivdurchlauf mehr pro Tageswechsel ist
        // hier vertretbar, gleiche Groessenordnung wie gridDraw selbst).
        $tm['gridDraw'] = microtime(true);
        $gridMonthPeak = (!$isFuture) ? $this->MonthlyPeakDraw($aid, $gridID, $start, $gridSign) : null;
        $tm['peak'] = microtime(true);

        $hasData = count($pv) > 0 || count($irr) > 0 || count($bat) > 0 || count($soc) > 0 || count($price) > 0 || count($spot) > 0
            || ($flow !== null && ($flow['hasData'] ?? false));
        foreach ($mpptSeries as $s) {
            $hasData = $hasData || count($s) > 0;
        }

        $sun = $this->SunRange($start);
        $gridEnergyDay = (!$isFuture) ? $this->GridEnergySummaryFor($start) : null;
        $tm['end'] = microtime(true);
        $this->SendDebug('Timing', sprintf('Tag %d: Reihen %.2f, Erwartung %.2f, Preis %.2f, Spot %.2f, Fluss %.2f, Netz %.2f, Spitze %.2f, Rest %.2f s (Einstrahlung %d Punkte)', $k, $tm['series'] - $tm['t0'], $tm['expected'] - $tm['series'], $tm['price'] - $tm['expected'], $tm['spot'] - $tm['price'], $tm['flow'] - $tm['spot'], $tm['gridDraw'] - $tm['flow'], $tm['peak'] - $tm['gridDraw'], $tm['end'] - $tm['peak'], count($irr)), 0);

        return [
            'k'        => $k,
            'id'       => date('Y-m-d', $start),
            'label'    => date('d.m.Y', $start),
            'hasData'  => $hasData,
            // Sonnenaufgang-1h/Sonnenuntergang+1h in ms - nur fuer den
            // Reiter "PV & Einstrahlung" als x-Achsen-Bereich genutzt
            // (Dietmars Wunsch: Nachtstunden ohne Erzeugung nicht anzeigen).
            'sunStart' => $sun[0] * 1000,
            'sunEnd'   => $sun[1] * 1000,
            // Kalendertag-Grenzen in ms (NICHT wie $end oben auf "jetzt"
            // gedeckelt) - der Batterie-Reiter soll auch am heutigen Tag
            // immer die vollen 0-24 Uhr zeigen, statt die x-Achse an der
            // aktuellen Uhrzeit abzuschneiden (Dietmars Wunsch,
            // 28.07.2026).
            'dayStart' => $start * 1000,
            // strtotime('+1 day', ...) statt +86400: an DST-Tagen sonst
            // eine falsche x-Achsen-Obergrenze fuer den Batterie-Reiter
            // (Verbund-DST-Audit, 27.08.2026).
            'dayEnd'   => strtotime('+1 day', $start) * 1000,
            'pv'       => $pv,
            'irr'      => $irr,
            'expected' => $expected,
            'bat'      => $bat,
            'soc'      => $soc,
            'mppt'     => $mpptSeries,
            'price'    => $price,
            'spot'     => $spot,
            'flow'     => $flow,
            'gridDraw' => $gridDraw,
            // Bezugsenergie Tag/Monat/Jahr bezogen auf DIESEN Tag (fuer die
            // Legende beim Navigieren, Dietmar 28.08.2026).
            'gridEnergy' => $gridEnergyDay,
            'gridMonthPeak' => $gridMonthPeak,
        ];
    }

    /**
     * Baut die Nutzlast fuer ein navigierbares Tage-Fenster (Ansicht
     * "Tag (Verlauf)") - Muster: InverterHubMonitor::BuildPayload(),
     * WINDOW_DAYS=8. Ein kleines Fenster wird weiterhin eager mit jedem
     * Render() mitgeschickt; alles darueber hinaus holt sich das Frontend
     * per requestAction('dayData') nach - siehe BuildDayData().
     */
    private function buildPayload(bool $fresh = false): array
    {
        // Mehrere gleichzeitige Aufrufe (Kachel oeffnen + Nachforderung + Timer)
        // bauten das Paket parallel mehrfach (Forum 25.11.2026: jeder Tag zweimal
        // im Debug). Jetzt: nur einer baut, die anderen warten und nehmen sein
        // Ergebnis (20 s gueltig). $fresh (Konfigurationsaenderung, Nachforderung)
        // baut immer neu.
        $sem = 'NRGDASHPV_build_' . $this->InstanceID;
        $locked = IPS_SemaphoreEnter($sem, 60000);
        try {
            if (!$fresh) {
                $raw = (string) $this->GetBuffer('PvBuilt');
                $sep = strpos($raw, '|');
                if ($sep !== false && (time() - (int) substr($raw, 0, $sep)) < 20) {
                    $bin = base64_decode(substr($raw, $sep + 1), true);
                    $d = ($bin === false || !function_exists('gzuncompress')) ? null : json_decode((string) @gzuncompress($bin), true);
                    if (is_array($d)) {
                        return $d;
                    }
                }
            }
            $payload = $this->buildPayloadUncached();
            if (function_exists('gzcompress')) {
                $z = @gzcompress((string) json_encode($payload), 6);
                $this->SetBuffer('PvBuilt', $z === false ? '' : (time() . '|' . base64_encode($z)));
            }
            return $payload;
        } finally {
            if ($locked) {
                IPS_SemaphoreLeave($sem);
            }
        }
    }

    private function buildPayloadUncached(): array
    {
        $aid = $this->ArchiveID();
        $pvID = $this->PvPowerID();
        $irrID = $this->readIntProperty('IrradianceID', 0);
        $tempID = $this->readIntProperty('TemperatureID', 0);
        $tc = $this->readFloatProperty('TempCoeff', -0.40);
        $batID = $this->BatPowerID();
        $socID = $this->SocID();
        $mppt = $this->MpptPowerIDs();
        $model = $this->PvfModel();
        // Nur wenn die Anzahl PVF-Generatoren zur Anzahl gefundener MPPT-
        // Straenge passt, ist die 1:1-Zuordnung "Generator N = Strang N"
        // (Reihenfolge von PVF_GetGenerators()) belastbar genug fuer eine
        // Erwartungskurve je Strang (Dietmars Wunsch, 28.07.2026).
        $mpptModelUsable = ($model !== null && isset($model['generatorKwp']) && count($mppt) > 0 && count($model['generatorKwp']) === count($mppt));
        // Anteil je Strang an der Gesamt-kWp - die Erwartungskurve je Strang
        // hat exakt dieselbe Form wie die bereits gesendete Gesamt-
        // Erwartungskurve ($expected), nur mit einem anderen kWp-Faktor
        // skaliert (Einstrahlung, PR und Temperaturableitung sind fuer alle
        // Straenge identisch). Statt je Strang eine komplett eigene 5-Minuten-
        // Zeitreihe ueber alle WINDOW_DAYS zu senden (hat den Ausgabepuffer
        // gesprengt: "Output-Buffer exceeds Limit", live gefunden 28.07.2026),
        // schickt das Backend nur DIESEN einen Skalar je Strang - das
        // Frontend multipliziert ihn clientseitig mit den ohnehin schon
        // vorhandenen Punkten von d.expected.
        $mpptShare = [];
        if ($mpptModelUsable) {
            $mpptShare = array_combine(array_keys($mppt), array_map(function ($kwp) use ($model) {
                return $model['totalKwp'] > 0.0 ? $kwp / $model['totalKwp'] : 0.0;
            }, $model['generatorKwp']));
        }

        $tBuild = microtime(true);
        $days = [];
        // k=-1 (morgen) zusaetzlich zu k=0..WINDOW_DAYS-2 (heute rueckwaerts) -
        // NUR der Strompreis-Reiter kann einen Folgetag ueberhaupt fuellen
        // (TIBBERGR_GetPriceCurve liefert morgen, sobald Tibber die Preise
        // veroeffentlicht hat); Dietmars Wunsch, 28.07.2026: "Morgen" muss
        // per Vor-Navigation erreichbar sein. Bewusst als ZUSAETZLICHER Tag
        // VOR dem bisherigen Fenster eingefuegt (Index 0 bleibt "heute" fuer
        // den JS-Default idx=1, nicht 0 - siehe module.html) statt das
        // Fenster nach vorn zu verschieben, damit alle anderen Reiter beim
        // Oeffnen der Kachel unveraendert mit "heute" starten. Dieses kleine
        // Fenster wird weiterhin EAGER mit jedem Render()-Timer-Tick
        // mitgeschickt (sofortige Vor/Zurueck-Navigation ohne Wartezeit);
        // alles darueber hinaus holt sich das Frontend seit Dietmars Fund
        // vom 23.08.2026 ("warum komme ich nur bis zum 17.08. zurueck? -
        // Prinzipiell moechte ich in allen Reitern alle Tage sehen")
        // einzeln per requestAction('dayData', {k}) nach - siehe BuildDayData()
        // und RequestAction(). Kein fixes Fenster mehr, das die Navigation
        // nach hinten begrenzt.
        for ($k = -1; $k < self::WINDOW_DAYS - 1; $k++) {
            $days[] = $this->BuildDayData($k, $aid, $pvID, $irrID, $tempID, $tc, $batID, $socID, $mppt, $model);
        }
        $tDays = microtime(true);
        $this->SendDebug('Timing', sprintf('Tageskurven (%d Tage): %.2f s', count($days), $tDays - $tBuild), 0);

        // Woche/Monat/Jahr/Gesamt/Benutzerdefiniert: EIN Archivdurchlauf pro
        // Serie ueber SPAN_YEARS Jahre (Tages-kWh), das Frontend gruppiert
        // daraus die jeweilige Ansicht selbst - kein erneuter Archivzugriff
        // bei jedem Ansichts-/Zeitraumwechsel.
        $energyMppt = [];
        foreach ($mppt as $n => $vid) {
            $energyMppt[$n] = $aid > 0 ? $this->DailyEnergyMap($aid, $vid) : [];
        }
        // Einstrahlung/PV erwartet fehlten in der ersten Fassung der
        // Energie-Ansichten (Dietmar, 28.07.2026: "Woche zeigt nur PV-
        // Erzeugung") - bewusst nachgezogen, damit "PV & Einstrahlung"
        // auch hier alle drei Linien der Tagesansicht spiegelt.
        $tEn0 = microtime(true);
        $this->SendDebug('Timing', sprintf('Energie Straenge: %.2f s', $tEn0 - $tDays), 0);
        $energyIrr = $aid > 0 ? $this->DailyEnergyMap($aid, $irrID) : [];
        $this->SendDebug('Timing', sprintf('Energie Einstrahlung (#%d): %.2f s, %d Tage', $irrID, microtime(true) - $tEn0, count($energyIrr)), 0);
        // Temperaturkorrektur auch hier (Fund der Prognose-Sitzung,
        // 28.07.2026) - bewusst ein GROBER Tagesdurchschnitt statt der
        // exakten 5-Minuten-Kopplung aus dem Tagesverlauf: eine echte
        // Integration ueber 5 Jahre x 5-Minuten-Werte je Serie waere fuer
        // einen einzelnen Kachel-Aufbau zu teuer. $avgIrrWm2 wird aus dem
        // bereits vorhandenen "Tages-kWh"-Kunstgriff zurueckgerechnet
        // (kwhEquivalent = Avg*24/1000 → Avg = kwhEquivalent*1000/24).
        $energyTemp = ($aid > 0 && $tempID > 0) ? $this->DailyAverageMap($aid, $tempID) : [];
        $energyExpected = [];
        if ($model !== null) {
            // Gleicher Kunstgriff wie im Tagesverlauf: Einstrahlung(W/m^2)
            // * totalKwp * PR - hier auf der bereits zu "Tages-kWh"
            // hochgerechneten Einstrahlungs-Reihe angewendet (derselbe
            // Avg*24/1000-Kunstgriff, der Faktor kuerzt sich identisch weg).
            foreach ($energyIrr as $day => $kwhEquivalent) {
                $derate = 1.0;
                if (isset($energyTemp[$day])) {
                    $avgIrrWm2 = $kwhEquivalent * 1000.0 / 24.0;
                    $derate = $this->DerateFactor((float) $energyTemp[$day], $avgIrrWm2, $tc);
                }
                $energyExpected[$day] = round($kwhEquivalent * $model['totalKwp'] * $model['pr'] * $derate, 2);
            }
        }
        $tEn1 = microtime(true);
        $energy = [
            'pv'       => $aid > 0 ? $this->DailyEnergyMap($aid, $pvID) : [],
            'bat'      => $aid > 0 ? $this->DailyEnergyMap($aid, $batID) : [],
            'irr'      => $energyIrr,
            'expected' => $energyExpected,
            'mppt'     => $energyMppt,
        ];
        $this->SendDebug('Timing', sprintf('Energie PV/Akku: %.2f s', microtime(true) - $tEn1), 0);

        $tRest = microtime(true);
        $payload = [
            'ok'       => true,
            // Instanz-ID als Namensraum fuer die Legenden-Sichtbarkeit
            // (localStorage im Frontend) - Muster: InverterHubMonitor.
            'uid'      => (string) $this->InstanceID,
            // Manuelle Theme-Angabe statt Erkennung (siehe Kommentar bei
            // RegisterPropertyBoolean('LightTheme',...) in Create()).
            'lightTheme' => (bool) $this->ReadPropertyBoolean('LightTheme'),
            'darkTheme'  => (bool) $this->ReadPropertyBoolean('DarkTheme'),
            'autoCycleTabs' => (bool) $this->ReadPropertyBoolean('AutoCycleTabs'),
            'hasPv'    => $pvID > 0,
            'hasYearHistory' => count($this->ManualHistory()) > 0,
            'hasIrr'   => $irrID > 0,
            'hasModel' => $model !== null,
            'hasMpptModel' => $mpptModelUsable,
            'hasEnergyFlow' => $this->singleInverterHubID() > 0 || count($this->MeterHubAssignments()) > 0,
            'hasGrid'  => $this->GridPowerID() > 0,
            // Quell-Verfuegbarkeit fuer die automatische Reiter-Sichtbarkeit
            // (Dietmar, 28.08.2026): Reiter ohne Datenquelle werden
            // ausgeblendet, Reiter mit Quelle aber ohne aktuelle Daten rot
            // eingefaerbt (siehe updateTabStates() in module.html).
            'hasTibber' => $this->TibberInstanceID() > 0,
            'hasSpot'   => $this->SpotInstanceID() > 0,
            'spotQuelle' => $this->SpotCurve()['quelle'],
            'hasEms'   => $this->EmsInstanceID() > 0,
            // Netzbezug/-einspeisung stammt bei verzoegert archivierenden
            // Zaehlern (Inexogy/MeterHub, MHUB_GetFunctions()-Feld
            // "latency"==="delayed") mit 15-45 Min. Nachlauf aus dem
            // Archiv - MeterHub-Sitzung, 27.08.2026: Feature-Wunsch
            // Dietmars, diese Backfill-Grenze im Strompreis-Reiter sichtbar
            // zu machen, statt den Lastgang implizit als "bis jetzt"
            // vollstaendig erscheinen zu lassen. null bei Echtzeit-Zaehlern
            // (kein Nachlauf, keine Anzeige noetig).
            'gridWatermarkTs' => $this->GridArchiveWatermarkTs(),
            // Tages-/Monats-/Jahres-Bezugsenergie fuer die Legende im
            // Strompreis-Reiter (Dietmar, 27.08.2026: "hinter dem
            // Netzbezug die Tages, Monats und Jahresenergie").
            'gridEnergy' => $this->GridEnergySummary(),
            // Animationsstil der Reiterleiste (Doppelpfeil-Variable, 0-3).
            'tabAnim'  => (int) $this->GetValue('TabAnimation'),
            // PV-Prognoseprofil (heute+morgen) fuer die Helligkeit der
            // Sonnenstand-Tattoos (Dietmar, 28.08.2026: "die Sonnen und
            // irgendwie auch deren Intensität an die PV Prognose koppeln")
            // - leer, wenn kein Prognose-Modul installiert ist.
            'pvfSun'   => $this->PvfSunForecast(),
            'mpptShare' => $mpptShare,
            'hasBat'   => $batID > 0,
            'hasSoc'   => $socID > 0,
            'mpptKeys' => array_keys($mppt),
            'days'     => $days,
            'energy'   => $energy,
            // Tagesplan NICHT mehr Teil des Haupt-Payloads (Dietmar,
            // 21.08.2026: "Laden benoetigt sehr lange") - PVF_GetForecast()/
            // LFC_GetForecast() koennen intern bis zu LFC_LookbackDays
            // (Default 365!) Kandidatentage durchsuchen, macht bei jedem
            // Render() (alle 5 Minuten, UNABHAENGIG vom gerade sichtbaren
            // Reiter) unnoetig teure Archivzugriffe. Nur noch 'hasEms' als
            // billiger Hinweis, ob der Reiter ueberhaupt sinnvoll ist -
            // die eigentlichen Daten holt requestAction('dayPlanLoad') erst,
            // wenn der Tagesplan-Reiter tatsaechlich geoeffnet wird (gleiches
            // Nachforder-Muster wie Bilanz/Jahresvergleich).
            'hasEms'   => $this->EmsInstanceID() > 0,
            // Versteckter Szenarienvergleich - siehe ScenarioCompareAvailable().
            // Ohne die per Skript gesetzte Property bleibt dieses Feld immer
            // false, der "Szenarien"-Reiter also unsichtbar (kein Formular-
            // Hinweis, dass es ihn gibt).
            'hasScenarios' => $this->ScenarioCompareAvailable(),
            'hasStromGedacht' => $this->StromGedachtInstanceID() > 0,
            // Editor fuer manuelle Tagesplan-Eintraege (EMS 0.76.0, Vertrag manualplan 1.0)
            'hasManualPlan' => $this->EmsInstanceID() > 0,
            'engine'   => ($this->readStringProperty('Engine', self::DEF_ENGINE) === 'highcharts') ? 'highcharts' : 'echarts',
            'bg'       => $this->ColorOrEmpty($this->readIntProperty('ColorBackground', self::DEF_BACKGROUND)),
            'balanceColors' => $this->BalanceColors(),
            'font'     => $this->FontStack($this->readStringProperty('FontFamily', self::DEF_FONT)),
            // Einfuehrungs-Tour (29.08.2026) - Rueckkanal fuer die
            // Bestaetigung per WebHook, siehe ProcessHookData()/dismissTour()
            // in module.html.
            'hookPath' => '/hook/nrgdashpvmonitor' . $this->InstanceID,
            'showTour' => !(bool) $this->ReadAttributeBoolean('TourSeen'),
        ];
        $this->SendDebug('Timing', sprintf('Uebrige Felder (Preise, Netz, Prognose): %.2f s, gesamt %.2f s', microtime(true) - $tRest, microtime(true) - $tBuild), 0);
        return $payload;
    }

    /**
     * Zentrierter gleitender Mittelwert ueber $win Punkte - Muster:
     * InverterHubMonitor::SmoothPoints() (glaettet BMS-Rauschen, z.B. SOC).
     * Zeitstempel bleiben erhalten.
     */
    private function SmoothPoints(array $pts, int $win): array
    {
        $n = count($pts);
        if ($n < 3 || $win < 2) {
            return $pts;
        }
        $half = intdiv($win, 2);
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $lo = max(0, $i - $half);
            $hi = min($n - 1, $i + $half);
            $sum = 0.0;
            $c = 0;
            for ($j = $lo; $j <= $hi; $j++) {
                $sum += $pts[$j][1];
                $c++;
            }
            $out[] = [$pts[$i][0], round($sum / $c, 1)];
        }
        return $out;
    }
}
