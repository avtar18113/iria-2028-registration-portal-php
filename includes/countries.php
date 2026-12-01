<?php
/**
 * includes/countries.php — countries with ISO code and phone (WhatsApp) dial code.
 *
 *   reg_countries()            -> ['India', 'Albania', ...]          (names)
 *   reg_country_list()         -> [['name'=>, 'iso'=>, 'dial'=>], ...]
 *   reg_country_dial('India')  -> '91'
 *   reg_countries_for($form)   -> names offered on that form
 *   reg_whatsapp_link($dial, $number)
 *
 * Afghanistan, Iraq, Pakistan and Sudan are left out as per the MHA notice on the form.
 */
if (!function_exists('reg_country_list')) {

    function reg_country_list(): array
    {
        static $list = null;
        if ($list !== null) {
            return $list;
        }
        $raw = [
            ['India', 'IN', '91'],
            ['Albania', 'AL', '355'], ['Algeria', 'DZ', '213'], ['Andorra', 'AD', '376'], ['Angola', 'AO', '244'],
            ['Antigua and Barbuda', 'AG', '1'], ['Argentina', 'AR', '54'], ['Armenia', 'AM', '374'],
            ['Australia', 'AU', '61'], ['Austria', 'AT', '43'], ['Azerbaijan', 'AZ', '994'], ['Bahamas', 'BS', '1'],
            ['Bahrain', 'BH', '973'], ['Bangladesh', 'BD', '880'], ['Barbados', 'BB', '1'], ['Belarus', 'BY', '375'],
            ['Belgium', 'BE', '32'], ['Belize', 'BZ', '501'], ['Benin', 'BJ', '229'], ['Bhutan', 'BT', '975'],
            ['Bolivia', 'BO', '591'], ['Bosnia and Herzegovina', 'BA', '387'], ['Botswana', 'BW', '267'],
            ['Brazil', 'BR', '55'], ['Brunei', 'BN', '673'], ['Bulgaria', 'BG', '359'], ['Burkina Faso', 'BF', '226'],
            ['Burundi', 'BI', '257'], ['Cambodia', 'KH', '855'], ['Cameroon', 'CM', '237'], ['Canada', 'CA', '1'],
            ['Cape Verde', 'CV', '238'], ['Central African Republic', 'CF', '236'], ['Chad', 'TD', '235'],
            ['Chile', 'CL', '56'], ['China', 'CN', '86'], ['Colombia', 'CO', '57'], ['Comoros', 'KM', '269'],
            ['Congo', 'CG', '242'], ['Costa Rica', 'CR', '506'], ['Croatia', 'HR', '385'], ['Cuba', 'CU', '53'],
            ['Cyprus', 'CY', '357'], ['Czech Republic', 'CZ', '420'], ['Democratic Republic of the Congo', 'CD', '243'],
            ['Denmark', 'DK', '45'], ['Djibouti', 'DJ', '253'], ['Dominica', 'DM', '1'], ['Dominican Republic', 'DO', '1'],
            ['Ecuador', 'EC', '593'], ['Egypt', 'EG', '20'], ['El Salvador', 'SV', '503'], ['Equatorial Guinea', 'GQ', '240'],
            ['Eritrea', 'ER', '291'], ['Estonia', 'EE', '372'], ['Eswatini', 'SZ', '268'], ['Ethiopia', 'ET', '251'],
            ['Fiji', 'FJ', '679'], ['Finland', 'FI', '358'], ['France', 'FR', '33'], ['Gabon', 'GA', '241'],
            ['Gambia', 'GM', '220'], ['Georgia', 'GE', '995'], ['Germany', 'DE', '49'], ['Ghana', 'GH', '233'],
            ['Greece', 'GR', '30'], ['Grenada', 'GD', '1'], ['Guatemala', 'GT', '502'], ['Guinea', 'GN', '224'],
            ['Guinea-Bissau', 'GW', '245'], ['Guyana', 'GY', '592'], ['Haiti', 'HT', '509'], ['Honduras', 'HN', '504'],
            ['Hong Kong', 'HK', '852'], ['Hungary', 'HU', '36'], ['Iceland', 'IS', '354'], ['Indonesia', 'ID', '62'],
            ['Iran', 'IR', '98'], ['Ireland', 'IE', '353'], ['Israel', 'IL', '972'], ['Italy', 'IT', '39'],
            ['Ivory Coast', 'CI', '225'], ['Jamaica', 'JM', '1'], ['Japan', 'JP', '81'], ['Jordan', 'JO', '962'],
            ['Kazakhstan', 'KZ', '7'], ['Kenya', 'KE', '254'], ['Kiribati', 'KI', '686'], ['Kuwait', 'KW', '965'],
            ['Kyrgyzstan', 'KG', '996'], ['Laos', 'LA', '856'], ['Latvia', 'LV', '371'], ['Lebanon', 'LB', '961'],
            ['Lesotho', 'LS', '266'], ['Liberia', 'LR', '231'], ['Libya', 'LY', '218'], ['Liechtenstein', 'LI', '423'],
            ['Lithuania', 'LT', '370'], ['Luxembourg', 'LU', '352'], ['Macau', 'MO', '853'], ['Madagascar', 'MG', '261'],
            ['Malawi', 'MW', '265'], ['Malaysia', 'MY', '60'], ['Maldives', 'MV', '960'], ['Mali', 'ML', '223'],
            ['Malta', 'MT', '356'], ['Marshall Islands', 'MH', '692'], ['Mauritania', 'MR', '222'],
            ['Mauritius', 'MU', '230'], ['Mexico', 'MX', '52'], ['Micronesia', 'FM', '691'], ['Moldova', 'MD', '373'],
            ['Monaco', 'MC', '377'], ['Mongolia', 'MN', '976'], ['Montenegro', 'ME', '382'], ['Morocco', 'MA', '212'],
            ['Mozambique', 'MZ', '258'], ['Myanmar', 'MM', '95'], ['Namibia', 'NA', '264'], ['Nauru', 'NR', '674'],
            ['Nepal', 'NP', '977'], ['Netherlands', 'NL', '31'], ['New Zealand', 'NZ', '64'], ['Nicaragua', 'NI', '505'],
            ['Niger', 'NE', '227'], ['Nigeria', 'NG', '234'], ['North Korea', 'KP', '850'], ['North Macedonia', 'MK', '389'],
            ['Norway', 'NO', '47'], ['Oman', 'OM', '968'], ['Palau', 'PW', '680'], ['Palestine', 'PS', '970'],
            ['Panama', 'PA', '507'], ['Papua New Guinea', 'PG', '675'], ['Paraguay', 'PY', '595'], ['Peru', 'PE', '51'],
            ['Philippines', 'PH', '63'], ['Poland', 'PL', '48'], ['Portugal', 'PT', '351'], ['Qatar', 'QA', '974'],
            ['Romania', 'RO', '40'], ['Russia', 'RU', '7'], ['Rwanda', 'RW', '250'], ['Saint Kitts and Nevis', 'KN', '1'],
            ['Saint Lucia', 'LC', '1'], ['Saint Vincent and the Grenadines', 'VC', '1'], ['Samoa', 'WS', '685'],
            ['San Marino', 'SM', '378'], ['Sao Tome and Principe', 'ST', '239'], ['Saudi Arabia', 'SA', '966'],
            ['Senegal', 'SN', '221'], ['Serbia', 'RS', '381'], ['Seychelles', 'SC', '248'], ['Sierra Leone', 'SL', '232'],
            ['Singapore', 'SG', '65'], ['Slovakia', 'SK', '421'], ['Slovenia', 'SI', '386'], ['Solomon Islands', 'SB', '677'],
            ['Somalia', 'SO', '252'], ['South Africa', 'ZA', '27'], ['South Korea', 'KR', '82'], ['South Sudan', 'SS', '211'],
            ['Spain', 'ES', '34'], ['Sri Lanka', 'LK', '94'], ['Suriname', 'SR', '597'], ['Sweden', 'SE', '46'],
            ['Switzerland', 'CH', '41'], ['Syria', 'SY', '963'], ['Taiwan', 'TW', '886'], ['Tajikistan', 'TJ', '992'],
            ['Tanzania', 'TZ', '255'], ['Thailand', 'TH', '66'], ['Timor-Leste', 'TL', '670'], ['Togo', 'TG', '228'],
            ['Tonga', 'TO', '676'], ['Trinidad and Tobago', 'TT', '1'], ['Tunisia', 'TN', '216'], ['Turkey', 'TR', '90'],
            ['Turkmenistan', 'TM', '993'], ['Tuvalu', 'TV', '688'], ['Uganda', 'UG', '256'], ['Ukraine', 'UA', '380'],
            ['United Arab Emirates', 'AE', '971'], ['United Kingdom', 'GB', '44'], ['United States', 'US', '1'],
            ['Uruguay', 'UY', '598'], ['Uzbekistan', 'UZ', '998'], ['Vanuatu', 'VU', '678'], ['Vatican City', 'VA', '39'],
            ['Venezuela', 'VE', '58'], ['Vietnam', 'VN', '84'], ['Yemen', 'YE', '967'], ['Zambia', 'ZM', '260'],
            ['Zimbabwe', 'ZW', '263'],
        ];
        $list = [];
        foreach ($raw as [$name, $iso, $dial]) {
            $list[] = ['name' => $name, 'iso' => $iso, 'dial' => $dial];
        }
        return $list;
    }

    function reg_countries(): array
    {
        return array_column(reg_country_list(), 'name');
    }

    function reg_country_dial(string $country): string
    {
        foreach (reg_country_list() as $c) {
            if ($c['name'] === $country) {
                return $c['dial'];
            }
        }
        return '';
    }

    /** All dial codes that exist in the list (for the mobile code dropdown). */
    function reg_dial_codes(): array
    {
        $codes = array_unique(array_column(reg_country_list(), 'dial'));
        sort($codes, SORT_NUMERIC);
        return $codes;
    }

    /** Country flag emoji from the ISO code (🇮🇳). */
    function reg_flag(string $iso): string
    {
        $iso = strtoupper($iso);
        if (!preg_match('/^[A-Z]{2}$/', $iso)) {
            return '';
        }
        return mb_chr(0x1F1E6 + ord($iso[0]) - 65, 'UTF-8') . mb_chr(0x1F1E6 + ord($iso[1]) - 65, 'UTF-8');
    }

    /** Countries offered on a form: India first on the Indian form, never on the International form. */
    function reg_countries_for(string $formType): array
    {
        $all = reg_country_list();
        if ($formType === 'international') {
            return array_values(array_filter($all, function ($c) { return $c['name'] !== 'India'; }));
        }
        return $all;
    }

    /** https://wa.me/<digits> link for a stored mobile (dial code + number). */
    function reg_whatsapp_link(string $fullDigits): string
    {
        $d = preg_replace('/\D+/', '', $fullDigits);
        return $d === '' ? '' : 'https://wa.me/' . $d;
    }
}
