<?php

declare(strict_types=1);

/** Build the EN + UK trip fuel cost calculator pages into ../site/_pages. */

require __DIR__ . '/lib.php';

const BASE = 'https://66ton99.org.ua';
const EN_URL = BASE . '/trip-calc';
const UK_URL = BASE . '/uk/trip-calc';

const DEF_DISTANCE = 250.0;
const DEF_CONSUMPTION = 7.5;
const DEF_EN_CURRENCY = 'EUR';
const DEF_UK_CURRENCY = 'UAH';

define('HERE', __DIR__);
define('OUT', dirname(__DIR__) . '/site');

// key, symbol, suffix, metricPrice (per L), imperialPrice (per US gal)
const CURRENCIES = [
    'UAH' => ['symbol' => '₴', 'suffix' => true,  'metricPrice' => 56,   'imperialPrice' => 212],
    'EUR' => ['symbol' => '€', 'suffix' => true,  'metricPrice' => 1.6,  'imperialPrice' => 6.05],
    'USD' => ['symbol' => '$', 'suffix' => false, 'metricPrice' => 0.95, 'imperialPrice' => 3.6],
    'PLN' => ['symbol' => 'zł', 'suffix' => true, 'metricPrice' => 6.4,  'imperialPrice' => 24.2],
    'GBP' => ['symbol' => '£', 'suffix' => false, 'metricPrice' => 1.44, 'imperialPrice' => 5.45],
];

// key, L/100 km, EN label, UK label
const PROFILES = [
    ['hybrid',    4.5,  'Hybrid / eco',        'Гібрид / еко'],
    ['eco',       5.5,  'Compact diesel',      'Компактний дизель'],
    ['compact',   6.5,  'Highway cruise',      'Траса'],
    ['mixed',     7.5,  'Mixed driving',       'Змішаний цикл'],
    ['crossover', 8.5,  'Crossover / estate',  'Кросовер / універсал'],
    ['city',      10.0, 'City traffic',        'Міський трафік'],
    ['suv',       12.0, 'Full-size SUV',       'Позашляховик'],
    ['van',       15.0, 'Loaded van / towing', 'Фургон / причіп'],
];

function fmt_num(float $value, int $digits, string $lang): string
{
    $dec = $lang === 'en' ? '.' : ',';
    $tho = $lang === 'en' ? ',' : "\u{00A0}";

    return number_format($value, $digits, $dec, $tho);
}

function fmt_money(float $amount, string $currency, string $lang): string
{
    $cur = CURRENCIES[$currency];
    $num = fmt_num($amount, 2, $lang);

    return $cur['suffix'] ? $num . "\u{00A0}" . $cur['symbol'] : $cur['symbol'] . $num;
}

function currency_options(string $defaultCurrency): string
{
    $out = [];
    foreach (CURRENCIES as $code => $meta) {
        $selected = $code === $defaultCurrency ? ' selected' : '';
        $out[] = '              <option value="' . $code . '"' . $selected . '>'
            . $code . ' · ' . $meta['symbol'] . '</option>';
    }

    return implode("\n", $out);
}

function profiles_json(string $lang): string
{
    $items = [];
    foreach (PROFILES as [$key, $l100, $enLabel, $ukLabel]) {
        $items[] = [
            'key' => $key,
            'l100' => $l100,
            'label' => $lang === 'en' ? $enLabel : $ukLabel,
        ];
    }

    return json_py($items);
}

function build_tbody(string $lang, string $currency): string
{
    $price = (float) CURRENCIES[$currency]['metricPrice'];
    $aria = $lang === 'en'
        ? 'Load {c} L/100 km ({label}) into the calculator'
        : 'Підставити {c} л/100 км ({label}) у калькулятор';

    $out = [];
    foreach (PROFILES as [$key, $l100, $enLabel, $ukLabel]) {
        $label = $lang === 'en' ? $enLabel : $ukLabel;
        $consText = fmt_num($l100, 1, $lang);
        $fuel = (DEF_DISTANCE * $l100) / 100;
        $costPer100 = $l100 * $price;
        $tripCost = $fuel * $price;
        $selected = $key === 'mixed' ? ' class="is-selected"' : '';
        $ariaText = str_replace(['{c}', '{label}'], [$consText, $label], $aria);

        $out[] = '                  <tr data-profile="' . $key . '"' . $selected . ">\n"
            . '                    <th scope="row"><button type="button" class="row-btn" aria-label="'
            . $ariaText . '"><span class="js-cons">' . $consText . "</span></button></th>\n"
            . '                    <td>' . $label . "</td>\n"
            . '                    <td class="js-fuel">' . fmt_num($fuel, 2, $lang) . "</td>\n"
            . '                    <td class="js-per100">' . fmt_money($costPer100, $currency, $lang) . "</td>\n"
            . '                    <td class="js-cost">' . fmt_money($tripCost, $currency, $lang) . "</td>\n"
            . '                  </tr>';
    }

    return implode("\n", $out);
}

/** @param list<array{string,string}> $items */
function faq_html(array $items): string
{
    $parts = ['            <div class="faq">'];
    foreach ($items as [$question, $answer]) {
        $parts[] = "              <details class=\"faq-item\">\n"
            . '                <summary class="faq-q"><h3>' . $question . "</h3></summary>\n"
            . '                <div class="faq-a">' . $answer . "</div>\n"
            . '              </details>';
    }
    $parts[] = '            </div>';

    return implode("\n", $parts);
}

function strip_tags_text(string $text): string
{
    return trim(preg_replace('/(*UCP)\s+/u', ' ', preg_replace('/<[^>]+>/u', '', $text)));
}

/** @param list<array{string,string}> $pairs */
function conv_html(array $pairs): string
{
    $body = [];
    foreach ($pairs as [$a, $b]) {
        $body[] = '              <div><dt>' . $a . '</dt><dd>' . $b . '</dd></div>';
    }

    return '            <dl class="conv-list">' . "\n" . implode("\n", $body) . "\n" . '            </dl>';
}

/** @param list<array{string,string}> $items */
function quicknav(array $items): string
{
    $out = [];
    foreach ($items as [$h, $t]) {
        $out[] = '              <li><a href="' . $h . '">' . $t . '</a></li>';
    }

    return implode("\n", $out);
}

// --------------------------------------------------------------------------
// ENGLISH
// --------------------------------------------------------------------------

$EN_FAQ = [
    [
        'How is trip fuel cost calculated?',
        '<p>Multiply the total distance by the fuel consumption per 100&nbsp;km, divide by 100 to get '
            . 'litres needed, then multiply by the fuel price per litre. For example, 250&nbsp;km at '
            . '7.5&nbsp;L/100&nbsp;km takes 18.75&nbsp;L; at 1.60&nbsp;€/L that equals 30.00&nbsp;€. '
            . 'Add tolls or parking to get the full out-of-pocket trip cost.</p>',
    ],
    [
        'How do I convert L/100&nbsp;km to US MPG?',
        '<p>Both scales are inverses of each other using the constant 235.214583 '
            . '(100&nbsp;×&nbsp;3.785411784&nbsp;L/gal&nbsp;÷&nbsp;1.609344&nbsp;km/mi). Divide '
            . '235.214583 by the L/100&nbsp;km value to get US MPG, or divide it by MPG to get '
            . 'L/100&nbsp;km. Switching to Imperial mode in the bar above converts your distance, '
            . 'consumption, tank size and fuel price automatically.</p>',
    ],
    [
        'Does switching currencies change my fuel price?',
        '<p>Only if the fuel price field still holds the previous currency\'s default figure. '
            . 'Once you type your own price from a station board or receipt, switching the currency '
            . 'symbol leaves your number untouched — no exchange-rate guessing happens behind the '
            . 'scenes.</p>',
    ],
    [
        'How does splitting cost between passengers work?',
        '<p>The calculator divides the total trip cost — fuel plus any optional tolls or parking — '
            . 'equally by the number of people in the car. Round up slightly if you want to cover '
            . 'small extras like washer fluid or wear.</p>',
    ],
    [
        'What does the tank fills figure tell me?',
        '<p>When you enter a tank capacity under Optional extras, the calculator divides required '
            . 'fuel by tank size. Anything under 1.00× fits in a single full tank; above 0.80× is '
            . 'worth planning a refuelling stop rather than running onto the reserve light.</p>',
    ],
    [
        'Why is real-world consumption higher than the brochure figure?',
        '<p>Lab test cycles leave out cold starts, crosswinds, winter tyres, roof boxes, air '
            . 'conditioning, hills and stop-and-go queues. Adding 10–15% to a manufacturer\'s combined '
            . 'figure gives a realistic road-trip budget.</p>',
    ],
];

$enFaqHtml = faq_html($EN_FAQ);
$enConvHtml = conv_html([
    ['4.5 L/100 km', '52.3 US MPG'],
    ['5.5 L/100 km', '42.8 US MPG'],
    ['6.5 L/100 km', '36.2 US MPG'],
    ['7.5 L/100 km', '31.4 US MPG'],
    ['8.5 L/100 km', '27.7 US MPG'],
    ['10.0 L/100 km', '23.5 US MPG'],
    ['12.0 L/100 km', '19.6 US MPG'],
    ['15.0 L/100 km', '15.7 US MPG'],
]);

$EN_CONTENT = <<<HTML
            <section id="formulas">
              <h2>How the math works</h2>
              <p>
                A fuel budget only depends on three inputs — effective distance, average fuel consumption
                and price per unit of fuel. The calculator adds optional tolls or parking on top and
                divides the result by distance and passenger count.
              </p>
              <p class="formula"><span>Metric · km and L/100 km</span>Fuel (L) = (Distance × [×2 if round trip] × Consumption) ÷ 100<br />Total = Fuel × Price + Extras</p>
              <p class="formula"><span>Imperial · miles and US MPG</span>Fuel (gal) = (Distance × [×2 if round trip]) ÷ MPG<br />Total = Fuel × Price + Extras</p>
              <p>
                The reference table next to the calculator evaluates the exact same formula across eight
                common vehicle profiles using your current distance and fuel price. Clicking any row loads
                its consumption straight into the form.
              </p>
            </section>

            <section id="real-world">
              <h2>Planning for real-world conditions</h2>
              <p>
                Official fuel-economy ratings are measured on a dynamometer under mild conditions. On an
                actual highway or mountain road, a few predictable factors move the number upward:
              </p>
              <ul>
                <li><strong>Aerodynamic drag</strong> grows with the square of speed. Cruising at
                  130&nbsp;km/h instead of 100&nbsp;km/h routinely adds 15–25% to fuel burn, and a roof
                  box adds more on top.</li>
                <li><strong>Cold weather and short hops</strong> keep the engine rich and tyres stiff
                  until fluids warm up, which hits city trips hardest.</li>
                <li><strong>Payload and elevation</strong> matter most when passing or climbing: four
                  passengers plus luggage need extra energy on every grade.</li>
                <li><strong>Tyre pressure and AC</strong> are small individually (2–5%), but together
                  they easily account for another half-litre per 100&nbsp;km.</li>
              </ul>
              <p>
                When budgeting a long trip, run your usual mixed figure first and leave a 10–15% buffer
                for traffic detours and headwinds.
              </p>
            </section>

            <section id="conversions">
              <h2>L/100&nbsp;km to US MPG at a glance</h2>
              <p>
                Because L/100&nbsp;km measures fuel per distance and MPG measures distance per fuel,
                the scale is reciprocal: <strong>MPG = 235.214583 ÷ (L/100&nbsp;km)</strong>. Note that
                US gallons (3.785&nbsp;L) are smaller than UK imperial gallons (4.546&nbsp;L).
              </p>
{$enConvHtml}
            </section>

            <section id="faq">
              <h2>Frequently asked questions</h2>
{$enFaqHtml}
            </section>

            <section id="source">
              <h2>Read the source, or fix it</h2>
              <p>
                This page is open source and generated alongside the rest of 66ton99.org.ua. One PHP
                generator emits both the English and Ukrainian versions from a single template so their
                formulas and layout cannot drift apart.
              </p>
              <ul>
                <li><strong>src/build_trip_calc.php</strong> — defaults, profiles, copy, FAQ and JSON-LD</li>
                <li><strong>src/template-trip-calc.html</strong> — the page shell and calculator logic</li>
                <li><strong>src/test.js</strong> — jsdom checks against the built pages</li>
              </ul>
              <p>
                Spotted an edge case or want another currency or vehicle profile? Open an issue or pull
                request at <a href="https://github.com/66Ton99/homepage" target="_blank"
                rel="noopener noreferrer">github.com/66Ton99/homepage</a>.
              </p>
            </section>
HTML;

$EN_QUICKNAV = [
    ['#calculator', 'Calculator'],
    ['#scenarios', 'Consumption table'],
    ['#formulas', 'How the math works'],
    ['#real-world', 'Real-world conditions'],
    ['#conversions', 'L/100 km to MPG'],
    ['#faq', 'FAQ'],
    ['#source', 'Source code'],
];

$EN_I18N = [
    'uKm' => 'km',
    'uMile' => 'mi',
    'uLiter' => 'L',
    'uGal' => 'gal',
    'uL100' => 'L / 100 km',
    'uMpg' => 'MPG',
    'lPriceMetric' => 'Fuel price / {s} per L',
    'lPriceImperial' => 'Fuel price / {s} per gal',
    'lDistMetric' => 'Distance / km',
    'lDistImperial' => 'Distance / mi',
    'lConsMetric' => 'Consumption / L/100 km',
    'lConsImperial' => 'Efficiency / US MPG',
    'lTankMetric' => 'Tank size / L',
    'lTankImperial' => 'Tank size / gal',
    'mPerKm' => 'Cost per km',
    'mPerMile' => 'Cost per mile',
    'mPerPerson' => 'Per person',
    'mPerPersonN' => 'Per person ({n})',
    'thCostFor' => 'for {d} {u}',
    'ctxOneWay' => 'one way',
    'ctxRound' => 'round trip',
    'ctxTotal' => '{d} {u} · {dir}',
    'ctxInvalidCons' => 'invalid consumption',
    'dirNoteOneWay' => 'One-way distance',
    'dirNoteRound' => 'Round-trip distance (×2)',
    'modeNoteMetric' => '<strong>Metric · {cur}.</strong> {dir}. Fuel = (distance × L/100 km) ÷ 100.',
    'modeNoteImperial' => '<strong>Imperial · {cur}.</strong> {dir}. Fuel = distance ÷ US MPG.',
    'stReady' => 'Ready',
    'stSplit' => 'Split ×{n}',
    'stZeroDist' => 'Zero distance',
    'stInvalid' => 'Check inputs',
    'msgReady' => 'Click any consumption profile in the table to load it, or share the current link.',
    'msgWithExtra' => 'Includes <strong>{fuel}</strong> for fuel plus <strong>{extra}</strong> in extra costs.',
    'msgSplit' => 'Split equally across <strong>{n}</strong> people: <strong>{p}</strong> each.',
    'msgZeroDist' => 'Enter a distance greater than zero to compute cost per unit distance.',
    'msgInvalid' => 'Enter non-negative values (and MPG greater than 0 in imperial mode).',
    'copied' => 'Copied',
    'sumTitle' => 'Trip cost calculation',
    'sumDist' => 'Distance',
    'sumCons' => 'Consumption',
    'sumPrice' => 'Fuel price',
    'sumExtra' => 'Extra costs',
    'sumFuel' => 'Fuel needed',
    'sumTotal' => 'Total cost',
    'sumPerDist' => 'Cost per unit distance',
    'sumPerPerson' => 'Per person ({n})',
    'sumTank' => 'Tank fills',
];

$enDefPrice = (float) CURRENCIES[DEF_EN_CURRENCY]['metricPrice'];
$enDefFuel = (DEF_DISTANCE * DEF_CONSUMPTION) / 100;
$enDefTotal = $enDefFuel * $enDefPrice;
$enDefPerKm = $enDefTotal / DEF_DISTANCE;

$EN = [
    'LANG' => 'en',
    'JS_LOCALE' => 'en-US',
    'OG_LOCALE' => 'en_US',
    'OG_LOCALE_ALT' => 'uk_UA',
    'CANONICAL' => EN_URL,
    'TITLE' => 'Trip Fuel Cost Calculator — Distance, Consumption &amp; Price',
    'OG_TITLE' => 'Trip Fuel Cost Calculator — Distance, Consumption &amp; Price',
    'DESC' => 'Free trip fuel cost calculator: enter fuel price, distance and L/100 km or MPG to get '
        . 'litres needed, total cost, cost per km, passenger split and a shareable link.',
    'OG_IMAGE' => BASE . '/og-trip-calc.png',
    'OG_IMAGE_ALT' => 'Trip fuel cost calculator for distance, consumption and fuel price',
    'HOME_HREF' => '/',
    'BRAND' => 'TRIP / COST',
    'TOPBAR_META' => 'Fuel budget · metric &amp; imperial',
    'TOPBAR_SIGNAL' => 'live calculator',
    'LANG_NAV_LABEL' => 'Language',
    'LANG_LINKS' => '<span aria-current="true" lang="en">EN</span><a href="/uk/trip-calc" hreflang="uk" '
        . 'lang="uk">УК</a>',
    'BREADCRUMB_LABEL' => 'Breadcrumb',
    'BC_HOME' => '66ton99.org.ua',
    'BC_CURRENT' => 'Trip cost calculator',
    'EYEBROW' => 'Road trip / fuel price · distance · consumption',
    'H1' => 'Trip fuel cost calculator',
    'HERO_P' => 'Work out how much fuel a drive takes and what it actually costs. Enter fuel price, '
        . 'distance and average consumption in L/100 km or US MPG, switch between one-way and round '
        . 'trip, split expenses across passengers and share the exact scenario via link.',
    'MAP_ALT' => 'Abstract route diagram connecting trip waypoints',
    'MAP_CAPTION' => 'route / fuel budget',
    'DIR_LEGEND' => 'Trip direction',
    'DIR_ONE_WAY' => 'One-way',
    'DIR_ROUND_TRIP' => 'Round trip',
    'UNIT_LEGEND' => 'Units',
    'UNIT_METRIC' => 'km · L/100 km',
    'UNIT_IMPERIAL' => 'mi · MPG',
    'CURRENCY_LABEL' => 'Currency',
    'CURRENCY_OPTIONS' => currency_options(DEF_EN_CURRENCY),
    'MODE_NOTE_DEFAULT' => '<strong>Metric · EUR (€).</strong> One-way distance. Fuel = (distance × L/100 km) ÷ 100.',
    'LAYOUT_LABEL' => 'Trip fuel calculator and consumption comparison table',
    'KICKER_CALC' => 'Live calculation',
    'H2_CALC' => 'Fuel cost &amp; split',
    'P_CALC' => 'Every readout updates as you type. Non-default settings are saved in the URL so you '
        . 'can send the exact estimate to someone else.',
    'L_PRICE_METRIC' => 'Fuel price / € per L',
    'DEF_PRICE' => (string) CURRENCIES[DEF_EN_CURRENCY]['metricPrice'],
    'L_DIST_METRIC' => 'Distance / km',
    'L_CONS_METRIC' => 'Consumption / L/100 km',
    'L_PASSENGERS' => 'Passengers',
    'OPT_TITLE' => 'Optional extras',
    'OPT_NOTE' => 'Tolls, parking &amp; tank size',
    'L_EXTRA' => 'Extra costs',
    'OPTIONAL' => 'optional',
    'L_TANK_METRIC' => 'Tank size / L',
    'DEF_TANK_PH' => '50',
    'BTN_CALC' => 'Calculate',
    'BTN_COPY_SUMMARY' => 'Copy summary',
    'BTN_COPY_LINK' => 'Copy link',
    'BTN_RESET' => 'Reset',
    'RESULTS_TITLE' => 'Result / trip readout',
    'ST_DEFAULT' => 'Ready',
    'C_TOTAL' => 'Total trip cost',
    'DEF_TOTAL' => fmt_money($enDefTotal, DEF_EN_CURRENCY, 'en'),
    'DEF_TOTAL_CTX' => '250 km · one way',
    'C_FUEL' => 'Fuel needed',
    'DEF_FUEL' => fmt_num($enDefFuel, 2, 'en') . "\u{00A0}L",
    'DEF_FUEL_CTX' => "7.5\u{00A0}L / 100 km",
    'M_PER_KM' => 'Cost per km',
    'DEF_PER_KM' => fmt_money($enDefPerKm, DEF_EN_CURRENCY, 'en') . '/km',
    'M_PER_PERSON' => 'Per person',
    'DEF_PER_PERSON' => fmt_money($enDefTotal, DEF_EN_CURRENCY, 'en'),
    'D_FUEL_COST' => 'Fuel only',
    'D_EXTRA_COST' => 'Extra costs',
    'D_DISTANCE' => 'Total distance',
    'D_TANK_FILLS' => 'Tank fills',
    'MSG_DEFAULT' => 'Click any consumption profile in the table to load it, or share the current link.',
    'SOURCE_NOTE' => 'Calculations run purely in your browser with no external requests. Actual fuel '
        . 'burn varies with speed, load, terrain, tyres and traffic.',
    'KICKER_TABLE' => 'Comparison table',
    'H2_TABLE' => 'Fuel use by vehicle profile',
    'P_TABLE' => 'Common consumption rates evaluated against your current distance and fuel price. '
        . 'Select a row to load it into the calculator.',
    'COUNT' => '8 profiles',
    'SCROLL_HINT' => 'Scroll sideways for cost per 100 and trip total →',
    'TABLE_CAPTION' => 'Estimated fuel needed and trip cost across eight vehicle fuel-consumption profiles',
    'TH_CONS' => 'Consumption',
    'U_CONS_METRIC' => 'L / 100 km',
    'TH_PROFILE' => 'Profile',
    'TH_FUEL' => 'Fuel',
    'U_FUEL_DEFAULT' => 'L · 250 km',
    'TH_PER100' => 'Per 100',
    'U_PER100_METRIC' => '€ / 100 km',
    'TH_COST' => 'Trip cost',
    'U_COST_DEFAULT' => 'for 250 km',
    'TBODY' => build_tbody('en', DEF_EN_CURRENCY),
    'TABLE_NOTE' => '<strong>Note:</strong> figures in this table cover fuel only and exclude optional '
        . 'tolls or parking.',
    'CONTENT' => $EN_CONTENT,
    'QUICKNAV_TITLE' => 'On this page',
    'QUICKNAV' => quicknav($EN_QUICKNAV),
    'FOOTER_L' => 'TRIP / COST — road trip calculator',
    'FOOTER_R' => 'Estimates only; leave a 10–15% margin when planning a fuel budget.',
    'I18N' => json_py($EN_I18N),
    'CURRENCIES' => json_py(CURRENCIES),
    'DEFAULT_CURRENCY' => DEF_EN_CURRENCY,
    'PROFILES' => profiles_json('en'),
    'FEATURES' => [
        'Fuel cost and total volume calculation',
        'One-way and round-trip distance modes',
        'Metric (km, L/100 km) and imperial (mi, US MPG) unit conversion',
        'Multi-currency selector (UAH, EUR, USD, PLN, GBP)',
        'Passenger cost splitting, extra tolls and tank-fill estimate',
        'Shareable query-string links and plain-text summary copy',
    ],
];

// --------------------------------------------------------------------------
// UKRAINIAN
// --------------------------------------------------------------------------

$UK_FAQ = [
    [
        'Як розрахувати вартість палива на поїздку?',
        '<p>Помножте фактичну відстань на середній розхід у л/100&nbsp;км і поділіть на 100 — '
            . 'отримаєте потрібний об\'єм палива в літрах. Далі помножте літри на ціну за літр. '
            . 'Наприклад, для 250&nbsp;км із розходом 7,5&nbsp;л/100&nbsp;км потрібно 18,75&nbsp;л; '
            . 'за ціни 56,00&nbsp;₴/л це становить 1&nbsp;050,00&nbsp;₴.</p>',
    ],
    [
        'Як перевести л/100&nbsp;км у милі на галон (US MPG)?',
        '<p>Це обернено пропорційні шкали зі сталою 235,214583 '
            . '(100&nbsp;×&nbsp;3,785411784&nbsp;л/гал&nbsp;÷&nbsp;1,609344&nbsp;км/милю). Поділіть '
            . '235,214583 на розхід у л/100&nbsp;км, щоб отримати US MPG, або навпаки. Перемикач '
            . 'одиниць угорі автоматично конвертує відстань, розхід, об\'єм бака й ціну палива.</p>',
    ],
    [
        'Чи змінюється ціна палива при перемиканні валюти?',
        '<p>Лише якщо у полі ціни досі стоїть значення за замовчуванням для попередньої валюти. '
            . 'Щойно ви ввели власну ціну з чека чи стели АЗС, зміна валюти залишає число без змін — '
            . 'жодних прихованих курсів обміну не використовується.</p>',
    ],
    [
        'Як працює розподіл витрат між пасажирами?',
        '<p>Калькулятор ділить повну вартість поїздки — паливо разом із додатковими витратами на '
            . 'платні дороги чи паркінг — порівну на вказану кількість людей в авто.</p>',
    ],
    [
        'Що означає показник заправок бака?',
        '<p>Якщо вказати об\'єм бака в розділі «Додатково», калькулятор покаже, яку частку бака '
            . 'піде на дорогу. Значення менше 1,00× означає, що вистачить однієї повної заправки; '
            . 'понад 0,80× — варто наперед запланувати АЗС на маршруті.</p>',
    ],
    [
        'Чому реальний розхід вищий за паспортний?',
        '<p>Випробувальні цикли не враховують прогрів на холодному старті, зустрічний вітер, '
            . 'зимову гуму, автобокс на даху, кондиціонер, підйоми та затори. Для реалістичного '
            . 'бюджету додайте 10–15% до заявленої цифри.</p>',
    ],
];

$ukFaqHtml = faq_html($UK_FAQ);
$ukConvHtml = conv_html([
    ['4,5 л/100 км', '52,3 US MPG'],
    ['5,5 л/100 км', '42,8 US MPG'],
    ['6,5 л/100 км', '36,2 US MPG'],
    ['7,5 л/100 км', '31,4 US MPG'],
    ['8,5 л/100 км', '27,7 US MPG'],
    ['10,0 л/100 км', '23,5 US MPG'],
    ['12,0 л/100 км', '19,6 US MPG'],
    ['15,0 л/100 км', '15,7 US MPG'],
]);

$UK_CONTENT = <<<HTML
            <section id="formulas">
              <h2>Як рахує калькулятор</h2>
              <p>
                Бюджет палива залежить лише від трьох величин: фактичної відстані, середнього розходу
                та ціни за одиницю пального. Додаткові витрати (платні дороги, паркінг) додаються зверху,
                а підсумкова сума ділиться на відстань і кількість пасажирів.
              </p>
              <p class="formula"><span>Метрична система · км і л/100 км</span>Паливо (л) = (Відстань × [×2 туди й назад] × Розхід) ÷ 100<br />Разом = Паливо × Ціна + Додатково</p>
              <p class="formula"><span>Імперська система · милі й US MPG</span>Паливо (гал) = (Відстань × [×2 туди й назад]) ÷ MPG<br />Разом = Паливо × Ціна + Додатково</p>
              <p>
                Таблиця порівняння праворуч обчислює ту саму формулу для восьми типових профілів авто
                за вашої поточної відстані й ціни пального. Клік по будь-якому рядку підставляє його
                розхід у форму.
              </p>
            </section>

            <section id="real-world">
              <h2>Поправка на реальні умови</h2>
              <p>
                Паспортні показники витрати пального заміряють на стенді за м'яких умов. На справжній
                дорозі кілька передбачуваних факторів підвищують розхід:
              </p>
              <ul>
                <li><strong>Аеродинамічний опір</strong> зростає пропорційно квадрату швидкості.
                  Рух 130&nbsp;км/год замість 100&nbsp;км/год зазвичай додає 15–25% витрати, а бокс на
                  даху — ще більше.</li>
                <li><strong>Холодна погода й короткі поїздки</strong> змушують двигун довше працювати на
                  збагаченій суміші, що найпомітніше в місті.</li>
                <li><strong>Завантаження і рельєф</strong> особливо впливають на обгонах і затяжних
                  підйомах: четверо пасажирів із багажем потребують більше енергії.</li>
                <li><strong>Тиск у шинах і кондиціонер</strong> окремо дають по 2–5%, але разом легко
                  додають ще пів літра на 100&nbsp;км.</li>
              </ul>
              <p>
                Плануючи далеку дорогу, беріть свій реальний змішаний розхід і закладайте запас 10–15%
                на об'їзди, затори та зустрічний вітер.
              </p>
            </section>

            <section id="conversions">
              <h2>Переведення л/100&nbsp;км у US MPG</h2>
              <p>
                Оскільки л/100&nbsp;км вимірює пальне на відстань, а MPG — відстань на пальне, шкали
                обернені: <strong>MPG = 235,214583 ÷ (л/100&nbsp;км)</strong>. Зверніть увагу, що
                американський галон (3,785&nbsp;л) менший за британський (4,546&nbsp;л).
              </p>
{$ukConvHtml}
            </section>

            <section id="faq">
              <h2>Часті запитання</h2>
{$ukFaqHtml}
            </section>

            <section id="source">
              <h2>Подивитися код або виправити його</h2>
              <p>
                Ця сторінка з відкритим кодом і збирається разом із рештою 66ton99.org.ua. Один
                PHP-генератор створює англійську та українську версії зі спільного шаблону, тож формули
                й верстка не можуть розійтися.
              </p>
              <ul>
                <li><strong>src/build_trip_calc.php</strong> — типові значення, профілі, тексти, FAQ і JSON-LD</li>
                <li><strong>src/template-trip-calc.html</strong> — каркас сторінки та логіка калькулятора</li>
                <li><strong>src/test.js</strong> — jsdom-тести на зібраних сторінках</li>
              </ul>
              <p>
                Знайшли помилку або хочете додати валюту чи профіль авто? Створіть issue чи надішліть
                pull request на <a href="https://github.com/66Ton99/homepage" target="_blank"
                rel="noopener noreferrer">github.com/66Ton99/homepage</a>.
              </p>
            </section>
HTML;

$UK_QUICKNAV = [
    ['#calculator', 'Калькулятор'],
    ['#scenarios', 'Таблиця розходу'],
    ['#formulas', 'Як рахує калькулятор'],
    ['#real-world', 'Реальні умови'],
    ['#conversions', 'л/100 км у MPG'],
    ['#faq', 'Часті запитання'],
    ['#source', 'Вихідний код'],
];

$UK_I18N = [
    'uKm' => 'км',
    'uMile' => 'миль',
    'uLiter' => 'л',
    'uGal' => 'гал',
    'uL100' => 'л / 100 км',
    'uMpg' => 'MPG',
    'lPriceMetric' => 'Ціна палива / {s} за л',
    'lPriceImperial' => 'Ціна палива / {s} за гал',
    'lDistMetric' => 'Відстань / км',
    'lDistImperial' => 'Відстань / миль',
    'lConsMetric' => 'Розхід / л/100 км',
    'lConsImperial' => 'Економічність / US MPG',
    'lTankMetric' => 'Об\'єм бака / л',
    'lTankImperial' => 'Об\'єм бака / гал',
    'mPerKm' => 'Ціна за км',
    'mPerMile' => 'Ціна за милю',
    'mPerPerson' => 'На особу',
    'mPerPersonN' => 'На особу ({n})',
    'thCostFor' => 'на {d} {u}',
    'ctxOneWay' => 'в один бік',
    'ctxRound' => 'туди й назад',
    'ctxTotal' => '{d} {u} · {dir}',
    'ctxInvalidCons' => 'некоректний розхід',
    'dirNoteOneWay' => 'Відстань в один бік',
    'dirNoteRound' => 'Відстань в обидва боки (×2)',
    'modeNoteMetric' => '<strong>Метрична · {cur}.</strong> {dir}. Паливо = (відстань × л/100 км) ÷ 100.',
    'modeNoteImperial' => '<strong>Імперська · {cur}.</strong> {dir}. Паливо = відстань ÷ US MPG.',
    'stReady' => 'Готово',
    'stSplit' => 'На {n} осіб',
    'stZeroDist' => 'Нульова відстань',
    'stInvalid' => 'Перевірте поля',
    'msgReady' => 'Оберіть профіль розходу в таблиці, щоб підставити його, або скопіюйте посилання.',
    'msgWithExtra' => 'У суму входить <strong>{fuel}</strong> за паливо та <strong>{extra}</strong> додаткових витрат.',
    'msgSplit' => 'Порівну на <strong>{n}</strong> осіб: по <strong>{p}</strong> з кожного.',
    'msgZeroDist' => 'Вкажіть відстань більшу за нуль, щоб обчислити ціну за одиницю відстані.',
    'msgInvalid' => 'Введіть невід\'ємні числа (і MPG більше 0 в імперському режимі).',
    'copied' => 'Скопійовано',
    'sumTitle' => 'Розрахунок вартості поїздки',
    'sumDist' => 'Відстань',
    'sumCons' => 'Розхід',
    'sumPrice' => 'Ціна палива',
    'sumExtra' => 'Додаткові витрати',
    'sumFuel' => 'Потрібно палива',
    'sumTotal' => 'Загальна вартість',
    'sumPerDist' => 'Вартість одиниці відстані',
    'sumPerPerson' => 'На особу ({n})',
    'sumTank' => 'Заправок бака',
];

$ukDefPrice = (float) CURRENCIES[DEF_UK_CURRENCY]['metricPrice'];
$ukDefFuel = (DEF_DISTANCE * DEF_CONSUMPTION) / 100;
$ukDefTotal = $ukDefFuel * $ukDefPrice;
$ukDefPerKm = $ukDefTotal / DEF_DISTANCE;

$UK = [
    'LANG' => 'uk',
    'JS_LOCALE' => 'uk-UA',
    'OG_LOCALE' => 'uk_UA',
    'OG_LOCALE_ALT' => 'en_US',
    'CANONICAL' => UK_URL,
    'TITLE' => 'Калькулятор вартості поїздки — паливо, відстань, розхід',
    'OG_TITLE' => 'Калькулятор вартості поїздки — паливо, відстань, розхід',
    'DESC' => 'Онлайн-калькулятор вартості поїздки на авто: введіть ціну палива, відстань і розхід у '
        . 'л/100 км або MPG — отримаєте об\'єм пального, суму, ціну за км та розподіл на пасажирів.',
    'OG_IMAGE' => BASE . '/og-trip-calc-uk.png',
    'OG_IMAGE_ALT' => 'Калькулятор вартості поїздки за ціною палива, відстанню та розходом',
    'HOME_HREF' => '/uk',
    'BRAND' => 'ПОЇЗДКА / ЦІНА',
    'TOPBAR_META' => 'Бюджет пального · км та милі',
    'TOPBAR_SIGNAL' => 'живий калькулятор',
    'LANG_NAV_LABEL' => 'Мова',
    'LANG_LINKS' => '<a href="/trip-calc" hreflang="en" lang="en">EN</a><span aria-current="true" '
        . 'lang="uk">УК</span>',
    'BREADCRUMB_LABEL' => 'Навігаційний ланцюжок',
    'BC_HOME' => '66ton99.org.ua',
    'BC_CURRENT' => 'Калькулятор поїздки',
    'EYEBROW' => 'Дорога / ціна палива · відстань · розхід',
    'H1' => 'Калькулятор вартості поїздки',
    'HERO_P' => 'Швидко порахуйте, скільки пального піде на дорогу і скільки це коштуватиме. Введіть '
        . 'ціну палива, відстань і середній розхід у л/100 км або US MPG, перемикайте поїздку туди й '
        . 'назад, діліть витрати між пасажирами й діліться точним розрахунком через посилання.',
    'MAP_ALT' => 'Абстрактна схема маршруту між контрольними точками',
    'MAP_CAPTION' => 'маршрут / бюджет пального',
    'DIR_LEGEND' => 'Напрямок',
    'DIR_ONE_WAY' => 'В один бік',
    'DIR_ROUND_TRIP' => 'Туди й назад',
    'UNIT_LEGEND' => 'Одиниці',
    'UNIT_METRIC' => 'км · л/100 км',
    'UNIT_IMPERIAL' => 'миль · MPG',
    'CURRENCY_LABEL' => 'Валюта',
    'CURRENCY_OPTIONS' => currency_options(DEF_UK_CURRENCY),
    'MODE_NOTE_DEFAULT' => '<strong>Метрична · UAH (₴).</strong> Відстань в один бік. Паливо = (відстань × л/100 км) ÷ 100.',
    'LAYOUT_LABEL' => 'Калькулятор поїздки та таблиця порівняння розходу',
    'KICKER_CALC' => 'Живий розрахунок',
    'H2_CALC' => 'Паливо та бюджет',
    'P_CALC' => 'Усі показники оновлюються під час введення. Змінені параметри записуються в URL, '
        . 'щоб ви могли надіслати точний розрахунок іншим.',
    'L_PRICE_METRIC' => 'Ціна палива / ₴ за л',
    'DEF_PRICE' => (string) CURRENCIES[DEF_UK_CURRENCY]['metricPrice'],
    'L_DIST_METRIC' => 'Відстань / км',
    'L_CONS_METRIC' => 'Розхід / л/100 км',
    'L_PASSENGERS' => 'Пасажирів',
    'OPT_TITLE' => 'Додатково',
    'OPT_NOTE' => 'Платні дороги, паркінг і бак',
    'L_EXTRA' => 'Додаткові витрати',
    'OPTIONAL' => 'необов\'язково',
    'L_TANK_METRIC' => 'Об\'єм бака / л',
    'DEF_TANK_PH' => '50',
    'BTN_CALC' => 'Розрахувати',
    'BTN_COPY_SUMMARY' => 'Копіювати звіт',
    'BTN_COPY_LINK' => 'Посилання',
    'BTN_RESET' => 'Скинути',
    'RESULTS_TITLE' => 'Результат / показники',
    'ST_DEFAULT' => 'Готово',
    'C_TOTAL' => 'Загальна вартість',
    'DEF_TOTAL' => fmt_money($ukDefTotal, DEF_UK_CURRENCY, 'uk'),
    'DEF_TOTAL_CTX' => '250 км · в один бік',
    'C_FUEL' => 'Потрібно палива',
    'DEF_FUEL' => fmt_num($ukDefFuel, 2, 'uk') . "\u{00A0}л",
    'DEF_FUEL_CTX' => "7,5\u{00A0}л / 100 км",
    'M_PER_KM' => 'Ціна за км',
    'DEF_PER_KM' => fmt_money($ukDefPerKm, DEF_UK_CURRENCY, 'uk') . '/км',
    'M_PER_PERSON' => 'На особу',
    'DEF_PER_PERSON' => fmt_money($ukDefTotal, DEF_UK_CURRENCY, 'uk'),
    'D_FUEL_COST' => 'Тільки паливо',
    'D_EXTRA_COST' => 'Додаткові витрати',
    'D_DISTANCE' => 'Повна відстань',
    'D_TANK_FILLS' => 'Заправок бака',
    'MSG_DEFAULT' => 'Оберіть профіль розходу в таблиці, щоб підставити його, або скопіюйте посилання.',
    'SOURCE_NOTE' => 'Розрахунки виконуються локально у браузері без зовнішніх запитів. Фактична '
        . 'витрата залежить від швидкості, завантаження, рельєфу, шин і трафіку.',
    'KICKER_TABLE' => 'Таблиця порівняння',
    'H2_TABLE' => 'Витрата за типом авто',
    'P_TABLE' => 'Типові значення розходу, перераховані для вашої поточної відстані й ціни пального. '
        . 'Оберіть рядок, щоб підставити його у калькулятор.',
    'COUNT' => '8 профілів',
    'SCROLL_HINT' => 'Гортайте таблицю вбік — вартість на 100 км і повна сума →',
    'TABLE_CAPTION' => 'Орієнтовний об\'єм палива та вартість поїздки для восьми профілів розходу',
    'TH_CONS' => 'Розхід',
    'U_CONS_METRIC' => 'л / 100 км',
    'TH_PROFILE' => 'Профіль',
    'TH_FUEL' => 'Паливо',
    'U_FUEL_DEFAULT' => 'л · 250 км',
    'TH_PER100' => 'На 100',
    'U_PER100_METRIC' => '₴ / 100 км',
    'TH_COST' => 'Вартість',
    'U_COST_DEFAULT' => 'на 250 км',
    'TBODY' => build_tbody('uk', DEF_UK_CURRENCY),
    'TABLE_NOTE' => '<strong>Примітка:</strong> значення в таблиці враховують лише пальне — без '
        . 'платних доріг і паркінгу.',
    'CONTENT' => $UK_CONTENT,
    'QUICKNAV_TITLE' => 'На цій сторінці',
    'QUICKNAV' => quicknav($UK_QUICKNAV),
    'FOOTER_L' => 'ПОЇЗДКА / ЦІНА — калькулятор витрат',
    'FOOTER_R' => 'Орієнтовний розрахунок; закладайте запас 10–15% на реальний бюджет дороги.',
    'I18N' => json_py($UK_I18N),
    'CURRENCIES' => json_py(CURRENCIES),
    'DEFAULT_CURRENCY' => DEF_UK_CURRENCY,
    'PROFILES' => profiles_json('uk'),
    'FEATURES' => [
        'Розрахунок об\'єму палива та загальної вартості поїздки',
        'Режими поїздки в один бік та туди й назад',
        'Перемикання метричних (км, л/100 км) і імперських (милі, US MPG) одиниць',
        'Вибір валюти (UAH, EUR, USD, PLN, GBP)',
        'Розподіл витрат між пасажирами, додаткові витрати й оцінка заправок бака',
        'Посилання зі станом розрахунку та копіювання текстового звіту',
    ],
];

// --------------------------------------------------------------------------
// JSON-LD
// --------------------------------------------------------------------------

/**
 * @param array<string,mixed>        $cfg
 * @param list<array{string,string}> $faqItems
 */
function build_jsonld(array $cfg, array $faqItems): string
{
    $url = $cfg['CANONICAL'];
    $lang = $cfg['LANG'];
    $title = str_replace('&amp;', '&', $cfg['TITLE']);

    $questions = [];
    foreach ($faqItems as [$q, $a]) {
        $questions[] = [
            '@type' => 'Question',
            'name' => strip_tags_text($q),
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => strip_tags_text($a)],
        ];
    }

    $graph = [
        [
            '@type' => 'Organization',
            '@id' => BASE . '/#organization',
            'name' => '66ton99.org.ua',
            'url' => BASE . '/',
        ],
        [
            '@type' => 'WebSite',
            '@id' => BASE . '/#website',
            'url' => BASE . '/',
            'name' => '66ton99.org.ua',
            'publisher' => ['@id' => BASE . '/#organization'],
            'inLanguage' => ['en', 'uk'],
        ],
        [
            '@type' => 'WebPage',
            '@id' => $url . '#webpage',
            'url' => $url,
            'name' => $title,
            'description' => $cfg['DESC'],
            'inLanguage' => $lang,
            'isPartOf' => ['@id' => BASE . '/#website'],
            'breadcrumb' => ['@id' => $url . '#breadcrumb'],
            'primaryImageOfPage' => ['@id' => $url . '#primaryimage'],
            'mainEntity' => ['@id' => $url . '#calculator'],
        ],
        [
            '@type' => 'ImageObject',
            '@id' => $url . '#primaryimage',
            'url' => $cfg['OG_IMAGE'],
            'contentUrl' => $cfg['OG_IMAGE'],
            'width' => 1200,
            'height' => 630,
            'caption' => $cfg['OG_IMAGE_ALT'],
        ],
        [
            '@type' => 'BreadcrumbList',
            '@id' => $url . '#breadcrumb',
            'itemListElement' => [
                [
                    '@type' => 'ListItem',
                    'position' => 1,
                    'name' => $cfg['BC_HOME'],
                    'item' => BASE . $cfg['HOME_HREF'],
                ],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $cfg['BC_CURRENT']],
            ],
        ],
        [
            '@type' => 'WebApplication',
            '@id' => $url . '#calculator',
            'name' => str_replace('&amp;', '&', $cfg['H1']),
            'url' => $url . '#calculator',
            'applicationCategory' => 'UtilitiesApplication',
            'applicationSubCategory' => 'Trip fuel cost calculator',
            'operatingSystem' => 'Any (web browser)',
            'browserRequirements' => 'Requires JavaScript',
            'inLanguage' => $lang,
            'isAccessibleForFree' => true,
            'publisher' => ['@id' => BASE . '/#organization'],
            'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD'],
            'featureList' => $cfg['FEATURES'],
        ],
        [
            '@type' => 'FAQPage',
            '@id' => $url . '#faq',
            'inLanguage' => $lang,
            'isPartOf' => ['@id' => $url . '#webpage'],
            'mainEntity' => $questions,
        ],
    ];

    return json_py(['@context' => 'https://schema.org', '@graph' => $graph], indent: 2);
}

/**
 * @param array<string,mixed>        $cfg
 * @param list<array{string,string}> $faqItems
 */
function render(array $cfg, array $faqItems, string $outPath): void
{
    $values = $cfg;
    $values['JSONLD'] = build_jsonld($cfg, $faqItems);
    unset($values['FEATURES']);

    render_template(file_get_contents(HERE . '/template-trip-calc.html'), $values, $outPath, OUT);
}

if (!is_dir(OUT)) {
    mkdir(OUT, 0o777, true);
}

render($EN, $EN_FAQ, OUT . '/_pages/trip-calc.html');
render($UK, $UK_FAQ, OUT . '/_pages/uk-trip-calc.html');
