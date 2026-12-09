<?php
// Plants private data for a victim buyer (V) and seller B, each value carrying a unique marker,
// so any response that shows one to someone else is a leak. Local test database only.
chdir(dirname(__DIR__, 2)); require 'config/helpers.php'; require 'tests/php/TestCase.php'; set_exception_handler(function($e){ fwrite(STDERR, get_class($e).': '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine().PHP_EOL); exit(1); });
$f = t_db_reset_fixture(); \DB::run('DELETE FROM rate_limits');
$M = 'MKRZQ';   // marker prefix
\DB::run("DELETE FROM users WHERE email='mkr-victim@test.local'");
$v = (int)\DB::insert("INSERT INTO users (name,email,password,role,status,verified,phone,address,phone_verified_at) VALUES (?,?,?,'buyer','active',1,?,?,NOW())",
    ["Victoria {$M}NAME", 'mkr-victim@test.local', password_hash('LocalTestPass123!', PASSWORD_BCRYPT), '+2348000{$M}', "{$M}HOME 12 Secret Close"]);
\DB::run("UPDATE users SET phone=? WHERE id=?", ['+234800099911', $v]);
\DB::run("UPDATE users SET phone=?, address=? WHERE id=?", ['+234800077722', "{$M}SELLERB-ADDRESS", $f['sellerB']]);
$pB = $f['products']['sellerB'][0]; $p = \DB::fetch('SELECT id,name,price FROM products WHERE id=?', [$pB]);
$ref = 'MKRV-' . bin2hex(random_bytes(3));
$oid = (int)\DB::insert("INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status,shipping_name,shipping_email,shipping_phone,shipping_addr,notes) VALUES (?,?,?,?,?,'processing','paid',?,?,?,?,?)",
    [$ref, $v, $p['price'], 0, $p['price'], "{$M}SHIPNAME", 'mkr-victim@test.local', '+234800099911', "{$M}SHIPADDR", "{$M}ORDERNOTE"]);
$oi = (int)\DB::insert("INSERT INTO order_items (order_id,product_id,seller_id,product_name,unit,price,qty,subtotal) VALUES (?,?,?,?,'kg',?,1,?)", [$oid, $pB, $f['sellerB'], $p['name'], $p['price'], $p['price']]);
\DB::run("INSERT INTO escrow_wallets (order_id,buyer_id,seller_id,amount_total,amount_released,amount_held,status) VALUES (?,?,?,?,0,?,'holding')", [$oid, $v, $f['sellerB'], $p['price'], $p['price']]);
$th = (int)\DB::insert("INSERT INTO msg_threads (buyer_id,seller_id,order_id,subject,last_msg_at) VALUES (?,?,?,?,NOW())", [$v, $f['sellerB'], $oid, "{$M}THREADSUBJECT"]);
\DB::run("INSERT INTO msg_messages (thread_id,sender_id,body) VALUES (?,?,?)", [$th, $v, "{$M}PRIVATEMESSAGE"]);
\DB::run("INSERT INTO notifications (user_id,type,title,message) VALUES (?,?,?,?)", [$v, 'info', "{$M}NOTIFTITLE", "{$M}NOTIFBODY"]);
\DB::run("REPLACE INTO seller_payout_accounts (seller_id,bank_code,bank_name,account_number,account_name) VALUES (?,?,?,?,?)", [$f['sellerB'], '058', "{$M}BANK", '0099887766', "{$M}ACCTNAME"]);
\DB::run("INSERT INTO disputes (order_id,opened_by,against_user_id,category,subject,description) VALUES (?,?,?,?,?,?)", [$oid, $v, $f['sellerB'], 'delivery', "{$M}DISPUTESUBJ", "{$M}DISPUTEBODY"]);
\DB::run("INSERT INTO wallet_transactions (user_id,amount,kind,reference,note) VALUES (?,?,?,?,?)", [$v, 777123, 'credit', "{$M}WTX" . $v, "{$M}WALLETNOTE"]);
\DB::run("INSERT INTO user_wallets (user_id,balance) VALUES (?,777123) ON DUPLICATE KEY UPDATE balance=777123", [$v]);
\DB::run("INSERT INTO partner_requests (kind,user_id,amount,details_json,partner,status) VALUES ('loan',?,500000,?,'x','new')", [$v, json_encode(['note' => "{$M}PARTNERDETAIL"])]);
\DB::run("INSERT INTO export_documents (seller_id,product_id,destination,doc_type,file,status,note) VALUES (?,?,?,?,?,?,?)", [$f['sellerB'], $pB, 'EU', 'phyto', "uploads/docs/{$M}DOCFILE.pdf", 'pending', "{$M}DOCNOTE"]);
\DB::run("INSERT INTO password_resets (user_id,token,expires_at) VALUES (?,?,NOW() + INTERVAL 1 DAY)", [$v, "{$M}RESETTOKEN" . bin2hex(random_bytes(3))]);
\DB::run("INSERT INTO offers (product_id,buyer_id,seller_id,qty,offer_price,note,status) VALUES (?,?,?,5,100,?,'pending')", [$pB, $v, $f['sellerB'], "{$M}OFFERNOTE"]);
\DB::run("INSERT INTO payment_intents (reference,gateway,purpose,target_id,user_id,amount,currency,status,meta) VALUES (?,?,?,?,?,?,?,?,?)", ["{$M}PAYREF" . bin2hex(random_bytes(3)), 'paystack', 'order', $oid, $v, 1000, 'NGN', 'paid', json_encode(['email' => 'mkr-victim@test.local'])]);
$conv = (int)\DB::insert("INSERT INTO ai_conversations (user_id,messages) VALUES (?,?)", [$v, json_encode([['role' => 'user', 'text' => "{$M}AICHAT"]])]);
\DB::run("INSERT INTO ai_actions (user_id,conversation_id,kind,params,summary) VALUES (?,?,?,?,?)", [$v, $conv, 'add_to_cart', '{}', "{$M}AIACTION"]);
\DB::run("INSERT INTO price_alerts (user_id,product_id,target_price,active) VALUES (?,?,1,1)", [$v, $pB]);
\DB::run("INSERT INTO saved_baskets (buyer_id,name) VALUES (?,?)", [$v, "{$M}BASKET"]);
$rfq = (int)\DB::insert("INSERT INTO rfqs (buyer_id,title,description,quantity,unit,status,expires_at) VALUES (?,?,?,1,'MT','open',NOW()+INTERVAL 5 DAY)", [$v, 'Victim public RFQ', 'public description ok']);
\DB::run("INSERT INTO rfq_quotes (rfq_id,seller_id,unit_price,message,status) VALUES (?,?,?,?,'pending')", [$rfq, $f['sellerB'], 999, "{$M}QUOTEMSG"]);
echo json_encode(['victim' => $v, 'victim_order' => $ref, 'victim_order_id' => $oid, 'order_item' => $oi, 'thread' => $th, 'conv' => $conv, 'rfq' => $rfq, 'sellerB' => $f['sellerB'], 'sellerA' => $f['sellerA'], 'buyer' => $f['buyer'], 'productB' => $pB, 'productA' => $f['products']['sellerA'][0]]);
