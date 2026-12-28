<?php

/**
 * admin/_contact_fields.php — contact inputs for edit (registration.php) and offline.php.
 * Needs: $row (values), $mCode, $mNum, $accSlots, $formType. Wrap in a 2-column grid.
 */
$v = function (string $k) use ($row) {
    return adm_h($row[$k] ?? '');
};
$countryList = array_column(reg_country_list(), 'name');
?>
<div><label class="adm-label">Title</label>
    <select name="title" class="adm-input" required><?php foreach (ADM_TITLES as $k => $t) { ?><option value="<?= $k ?>" <?= ($row['title'] ?? '') === $k ? ' selected' : '' ?>><?= $t ?></option><?php } ?></select>
</div>
<div><label class="adm-label">Gender</label>
    <select name="gender" class="adm-input" required>
        <option value="">Choose…</option><?php foreach (ADM_GENDERS as $g) { ?><option<?= ($row['gender'] ?? '') === $g ? ' selected' : '' ?>><?= $g ?></option><?php } ?>
    </select>
</div>
<div><label class="adm-label">First name</label><input name="fname" value="<?= $v('fname') ?>" class="adm-input" required maxlength="100"></div>
<div><label class="adm-label">Last name</label><input name="lname" value="<?= $v('lname') ?>" class="adm-input" maxlength="100"></div>
<div class="col-span-2"><label class="adm-label">Name on badge</label><input name="badgename" value="<?= $v('badgename') ?>" class="adm-input" maxlength="250" placeholder="Leave empty to use Title + Name"></div>
<div class="col-span-2"><label class="adm-label">Email</label><input type="email" name="email" value="<?= $v('email') ?>" class="adm-input" required maxlength="100"></div>
<div><label class="adm-label">Mobile code</label>
    <select name="mobile_code" class="adm-input" required>
        <option value="">Code</option><?php foreach (reg_dial_codes() as $c) { ?><option value="<?= adm_h($c) ?>" <?= (string)$mCode === (string)$c ? ' selected' : '' ?>>+<?= adm_h($c) ?></option><?php } ?>
    </select>
</div>
<div><label class="adm-label">Mobile number</label><input name="mobile_number" value="<?= adm_h($mNum) ?>" class="adm-input" required inputmode="numeric" maxlength="14"></div>
<div><label class="adm-label">Age</label><input type="number" name="age" value="<?= $v('age') ?>" class="adm-input" min="18" max="100" required></div>
<div><label class="adm-label">Meal</label>
    <select name="meal" class="adm-input"><?php foreach (ADM_MEALS as $k => $t) { ?><option value="<?= adm_h($k) ?>" <?= ($row['meal'] ?? '') === $k ? ' selected' : '' ?>><?= $t ?></option><?php } ?></select>
</div>
<div><label class="adm-label">Designation</label><input name="designation" value="<?= $v('designation') ?>" class="adm-input" maxlength="100"></div>
<div><label class="adm-label">Medical council no.</label><input name="medical_council_no" value="<?= $v('medical_council_no') ?>" class="adm-input" maxlength="100"></div>
<div class="col-span-2"><label class="adm-label">Institute / Hospital</label><input name="institute" value="<?= $v('institute') ?>" class="adm-input" maxlength="500"></div>
<div class="col-span-2"><label class="adm-label">Address</label><textarea name="address" rows="2" class="adm-input" maxlength="1000"><?= $v('address') ?></textarea></div>
<div><label class="adm-label">City</label><input name="city" value="<?= $v('city') ?>" class="adm-input" maxlength="100"></div>
<div><label class="adm-label">State</label><input name="state" value="<?= $v('state') ?>" class="adm-input" maxlength="100"></div>
<div><label class="adm-label">Country</label>
    <select name="country" class="adm-input" required>
        <option value="">Choose…</option><?php foreach ($countryList as $c) {
                                                if ($formType === 'international' && $c === 'India') {
                                                    continue;
                                                } ?><option<?= ($row['country'] ?? '') === $c ? ' selected' : '' ?>><?= adm_h($c) ?></option><?php } ?>
    </select>
</div>
<div><label class="adm-label">Pincode</label><input name="pincode" value="<?= $v('pincode') ?>" class="adm-input" maxlength="20"></div>
<?php for ($i = 1; $i <= $accSlots; $i++) { ?>
    <div><label class="adm-label">Accompanying #<?= $i ?> name</label><input name="a<?= $i ?>name" value="<?= $v("a{$i}name") ?>" class="adm-input" maxlength="60" required></div>
    <div><label class="adm-label">Accompanying #<?= $i ?> age</label><input type="number" name="a<?= $i ?>age" value="<?= $v("a{$i}age") ?>" class="adm-input" min="0" max="110"></div>
<?php } ?>