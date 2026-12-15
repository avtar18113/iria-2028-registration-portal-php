<?php
/**
 * slab.php — single source of truth for registration pricing.
 *
 *  - $REG_CATEGORIES : categories of each form (key => label, member type, badge text)
 *  - $REG_SLABS      : the 5 tariff periods with dates + prices
 *                      India = INR, International = USD. Every slab must price
 *                      every category + 'accompany'.
 *  - $REG_COUPONS    : coupon codes (final registration fee, in that form's currency)
 *
 * >>> To change dates or prices, edit $REG_SLABS only. <<<
 * When no slab covers today's date, the registration forms are closed.
 */
date_default_timezone_set('Asia/Calcutta');

$current_date = date('Ymd'); // legacy

$dollar_to_inr      = 97;     // INR charged per USD on the International form
$GST_RATE           = 0.18;
$REG_MAX_ACCOMPANY  = 3;
$REG_CLOSED_URL     = 'https://iria2028.com/';

// -------------------------------------------------------------------------
// Categories
// member_type: 'EM' = Emeritus, 'PLM' = Provisional Life Member,
//              'MEMBER' = any other verified IRIA member, null = no membership needed,
//              'PP' = Past President — verified by email against the
//                     complementary_person_allow table (category column = key below)
// -------------------------------------------------------------------------
$REG_CATEGORIES = [
    'india' => [
        'member'     => ['label' => 'IRIA Members',                       'member_type' => 'MEMBER', 'badge' => 'IRIA MEMBER',  'desc' => 'Verified IRIA member — full scientific access & conference kit'],
        'plm'        => ['label' => 'Provisional Life Members',           'member_type' => 'PLM',    'badge' => 'PLM DELEGATE', 'desc' => 'Verified Provisional Life Member — full scientific access'],
        'emeritus'   => ['label' => 'Emeritus Member',                    'member_type' => 'EM',     'badge' => 'EMERITUS',     'desc' => 'Verified Emeritus member — complimentary registration'],
        'past_president' => ['label' => 'Past President',                 'member_type' => 'PP',     'badge' => 'PAST PRESIDENT', 'desc' => 'IRIA Past President — complimentary registration (verified by email)'],
        'non_member' => ['label' => 'Non-Member Radiologist / Resident',  'member_type' => null,     'badge' => 'DELEGATE',     'desc' => 'Non-member radiologists & residents — full scientific access'],
        'trade'      => ['label' => 'Trade',                              'member_type' => null,     'badge' => 'TRADE',        'desc' => 'Medical device, pharma & industry professionals'],
    ],
    'international' => [
        'radiologist' => ['label' => 'Radiologist',                        'member_type' => null, 'badge' => 'INTL DELEGATE', 'desc' => 'International radiologists — full scientific access'],
        'resident'    => ['label' => 'Radiology Residents',                'member_type' => null, 'badge' => 'INTL RESIDENT', 'desc' => 'Residents in radiology training'],
        'allied'      => ['label' => 'Other Related Health Professionals', 'member_type' => null, 'badge' => 'INTL ALLIED',   'desc' => 'Technologists, physicists & allied professionals'],
    ],
];

// -------------------------------------------------------------------------
// Tariff slabs — checked top to bottom, first match wins. Dates are inclusive.
// DATES BELOW ARE PLACEHOLDERS — update them as required.
// -------------------------------------------------------------------------
$REG_SLABS = [
    [
        'key' => 'early', 'name' => 'Early Bird',
        'from' => '2000-01-01', 'to' => '2027-06-30',
        'india'         => ['member' => 9000,  'plm' => 8000,  'emeritus' => 0, 'past_president' => 0, 'non_member' => 10000, 'trade' => 10000, 'accompany' => 7500],
        'international' => ['radiologist' => 300, 'resident' => 250, 'allied' => 250, 'accompany' => 200],
    ],
    [
        'key' => 'discounted', 'name' => 'Discounted',
        'from' => '2027-07-01', 'to' => '2027-09-30',
        'india'         => ['member' => 10500, 'plm' => 9000,  'emeritus' => 0, 'past_president' => 0, 'non_member' => 11500, 'trade' => 11500, 'accompany' => 8000],
        'international' => ['radiologist' => 350, 'resident' => 300, 'allied' => 300, 'accompany' => 250],
    ],
    [
        'key' => 'regular', 'name' => 'Regular',
        'from' => '2027-10-01', 'to' => '2027-11-30',
        'india'         => ['member' => 11500, 'plm' => 10000, 'emeritus' => 0, 'past_president' => 0, 'non_member' => 13000, 'trade' => 13000, 'accompany' => 9000],
        'international' => ['radiologist' => 400, 'resident' => 350, 'allied' => 350, 'accompany' => 300],
    ],
    [
        'key' => 'late', 'name' => 'Late',
        'from' => '2027-12-01', 'to' => '2028-01-31',
        'india'         => ['member' => 13000, 'plm' => 11000, 'emeritus' => 0, 'past_president' => 0, 'non_member' => 15000, 'trade' => 15000, 'accompany' => 10000],
        'international' => ['radiologist' => 450, 'resident' => 400, 'allied' => 400, 'accompany' => 350],
    ],
    [
        'key' => 'spot', 'name' => 'Spot',
        'from' => '2028-02-01', 'to' => '2028-02-06',
        'india'         => ['member' => 20000, 'plm' => 15000, 'emeritus' => 0, 'past_president' => 0, 'non_member' => 20000, 'trade' => 20000, 'accompany' => 15000],
        'international' => ['radiologist' => 600, 'resident' => 500, 'allied' => 500, 'accompany' => 400],
    ],
];

// -------------------------------------------------------------------------
// Coupons
//   form       : 'india' or 'international' — the coupon works only on that form
//   price      : FINAL registration fee in that form's currency (before GST).
//                Applied only when it is lower than the category fee.
//   active     : false = code is rejected
//   max_uses   : 0 = unlimited, otherwise counted on PAID registrations
//   categories : optional list of category keys; empty = all categories of the form
// -------------------------------------------------------------------------
$REG_COUPONS = [
    'SRTLS300' => ['form' => 'international', 'price' => 200,  'active' => true,  'max_uses' => 0],
    'NRA300'   => ['form' => 'international', 'price' => 200,  'active' => true,  'max_uses' => 0],
    'MCR300'   => ['form' => 'international', 'price' => 200,  'active' => true,  'max_uses' => 0],
    'SRS300'   => ['form' => 'international', 'price' => 200,  'active' => true,  'max_uses' => 0],
    'KSR300'   => ['form' => 'international', 'price' => 200,  'active' => true,  'max_uses' => 0],
    'RST300'   => ['form' => 'international', 'price' => 200,  'active' => true,  'max_uses' => 0],
    'URS300'   => ['form' => 'international', 'price' => 200,  'active' => true,  'max_uses' => 0],
    'INR300'   => ['form' => 'india',         'price' => 9000, 'active' => false, 'max_uses' => 0],
];

// -------------------------------------------------------------------------
// Slab helpers
// -------------------------------------------------------------------------
if (!function_exists('reg_find_slab')) {
    function reg_find_slab(array $slabs, string $date): ?array
    {
        foreach ($slabs as $slab) {
            if ($date >= $slab['from'] && $date <= $slab['to']) {
                return $slab;
            }
        }
        return null;
    }

    /** "Till 10th Dec 2026" style label for a slab. */
    function reg_slab_label(array $slab): string
    {
        $to = strtotime($slab['to']);
        return $slab['name'] . ' — till ' . date('jS M Y', $to);
    }
}

// -------------------------------------------------------------------------
// Legacy variables (used by older admin pages). Do not use in new code.
// -------------------------------------------------------------------------
$REG_ACTIVE_SLAB = reg_find_slab($REG_SLABS, date('Y-m-d'));

$catSpecial = $REG_CATEGORIES['india']['emeritus']['label'];
$catPastPresident = $REG_CATEGORIES['india']['past_president']['label'];
$cat0 = $REG_CATEGORIES['india']['member']['label'];
$cat1 = $REG_CATEGORIES['india']['plm']['label'];
$cat2 = $REG_CATEGORIES['india']['non_member']['label'];
$cat3 = 'Accompanying Person';
$cat4 = $REG_CATEGORIES['india']['trade']['label'];
$cat5 = $REG_CATEGORIES['international']['radiologist']['label'];
$cat6 = $REG_CATEGORIES['international']['resident']['label'];
$cat7 = $REG_CATEGORIES['international']['allied']['label'];
$cat8 = 'Accompanying Person';

if ($REG_ACTIVE_SLAB) {
    $in = $REG_ACTIVE_SLAB['india'];
    $us = $REG_ACTIVE_SLAB['international'];
    $RegDate  = reg_slab_label($REG_ACTIVE_SLAB);
    $catPrice = $in['emeritus'];
    $catp0 = $in['member'];
    $catp1 = $in['plm'];
    $catp2 = $in['non_member'];
    $catp3 = $in['accompany'];
    $catp4 = $in['trade'];
    $catp5 = $us['radiologist'];
    $catp6 = $us['resident'];
    $catp7 = $us['allied'];
    $catp8 = $us['accompany'];
    unset($in, $us);
} else {
    $RegDate = 'Registration Closed';
    $catPrice = $catp0 = $catp1 = $catp2 = $catp3 = $catp4 = $catp5 = $catp6 = $catp7 = $catp8 = null;
}
