<?php
/** admin/logout.php */
require_once __DIR__ . '/_bootstrap.php';
if (adm_user()) {
    adm_check_csrf();
    adm_log('logout', null, 'Logged out');
}
adm_logout_session();
session_regenerate_id(true);
adm_flash('info', 'You have been logged out.');
adm_redirect('login.php');
