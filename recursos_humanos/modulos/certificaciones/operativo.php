<?php
require_once __DIR__.'/../../../includes/check_auth.php';
if ($_SERVER['REQUEST_METHOD']!=='GET') {http_response_code(405);exit('Utilice el panel de certificaciones');}
header('Location: panel.php');
exit;
