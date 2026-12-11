<?php

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Frame-Options: DENY');
header('Content-Type: text/html; charset=UTF-8');
ini_set('display_errors', '0');

$preview = null;
if (($_SERVER['HTTPS'] ?? '') === 'on' && in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
    $preview = LMSTicketPreview::getTicket($DB, $_GET['ticketview']);
}
if ($preview === null) {
    http_response_code(404);
}

$SMARTY->assign([
    '_RT_STATES' => $RT_STATES,
    'preview' => $preview,
    'login_url' => $preview ? '?m=helpdesk&op=view&id=' . intval($preview['id']) : '?',
]);
$SMARTY->display('module:helpdesk:ticketpreview.html');
