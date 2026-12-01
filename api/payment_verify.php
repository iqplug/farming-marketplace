<?php
// ============================================================
// IQP FARMS — Payment verification API (centralized route dispatch)
// ============================================================
require_once dirname(__DIR__) . '/config/helpers.php';

dispatchRoute('api.payment.verify');
