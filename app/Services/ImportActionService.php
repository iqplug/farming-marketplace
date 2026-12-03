<?php

namespace IqpBox\Services;

use IqpBox\Helpers\ActionGuard;
use IqpBox\Helpers\RedirectHelper;
use IqpBox\Repositories\CrmRepository;

final class ImportActionService
{
    public function __construct(
        private CrmRepository $crm = new CrmRepository(),
    ) {
    }

    public function importCsv(array $post, array $files): void
    {
        ActionGuard::requireLogin('/import-services.php');
        ActionGuard::requireAdmin('/import-services.php');
        $entity = preg_replace('/[^a-z_]/', '', $post['entity'] ?? '');
        $file = $files['csv_file'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            flash('error', 'CSV upload failed.');
            RedirectHelper::afterPost('/import-services.php');
        }
        $handle = fopen($file['tmp_name'], 'r');
        if (!$handle) {
            flash('error', 'Could not read CSV file.');
            RedirectHelper::afterPost('/import-services.php');
        }
        $header = fgetcsv($handle);
        $imported = 0;
        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) < 1) {
                continue;
            }
            $data = $header ? array_combine($header, array_pad($row, count($header), '')) : [];
            if (!$data) {
                continue;
            }
            if ($entity === 'crm' && dbTableExists('crm_contacts')) {
                if (empty($data['name'])) {
                    continue;
                }
                $this->crm->createContact([
                    'name' => sanitize($data['name']),
                    'company' => sanitize($data['company'] ?? ''),
                    'email' => sanitize($data['email'] ?? ''),
                    'phone' => sanitize($data['phone'] ?? ''),
                    'type' => sanitize($data['type'] ?? 'lead'),
                    'pipeline_stage' => sanitize($data['pipeline_stage'] ?? 'lead'),
                    'source' => sanitize($data['source'] ?? 'import'),
                ], (int)auth()['id']);
                $imported++;
            } elseif ($entity === 'products' && dbTableExists('products') && !empty($data['name'])) {
                $sellerId = (int)($data['seller_id'] ?? auth()['id']);
                \DB::run(
                    'INSERT INTO products (seller_id,name,description,price,unit,stock,moq,origin,status,image)
                     VALUES (?,?,?,?,?,?,?,?,?,?)',
                    [
                        $sellerId,
                        sanitize($data['name']),
                        sanitize($data['description'] ?? ''),
                        (float)($data['price'] ?? 0),
                        sanitize($data['unit'] ?? 'MT'),
                        (int)($data['stock'] ?? 0),
                        (float)($data['moq'] ?? 1),
                        sanitize($data['origin'] ?? 'Nigeria'),
                        sanitize($data['status'] ?? 'active'),
                        sanitize($data['image'] ?? '🌿'),
                    ]
                );
                $imported++;
            } elseif ($entity === 'categories' && dbTableExists('categories') && !empty($data['name'])) {
                \DB::run(
                    'INSERT INTO categories (name,slug,active) VALUES (?,?,?)',
                    [sanitize($data['name']), sanitize($data['slug'] ?? strtolower(preg_replace('/[^a-z0-9]+/', '-', $data['name']))), (int)($data['active'] ?? 1)]
                );
                $imported++;
            } elseif ($entity === 'users' && dbTableExists('users') && !empty($data['email'])) {
                $exists = \DB::fetch('SELECT id FROM users WHERE email=? LIMIT 1', [sanitize($data['email'])]);
                if ($exists) {
                    continue;
                }
                \DB::run(
                    'INSERT INTO users (name,email,password,role,status,phone) VALUES (?,?,?,?,?,?)',
                    [
                        sanitize($data['name'] ?? 'Imported User'),
                        sanitize($data['email']),
                        // Security audit (December 2026): imported accounts get an unguessable password (they use
                        // "Forgot password" to set their own) and only customer roles. Admin roles are given one by one
                        // in Users, where the rules on who may promote whom apply; a CSV must not get around them.
                        \IqpBox\Security\PasswordPolicy::hash(bin2hex(random_bytes(16))),
                        in_array($data['role'] ?? '', ['buyer', 'farmer', 'wholesaler'], true) ? $data['role'] : 'buyer',
                        in_array(strtolower($data['status'] ?? ''), ['active', 'suspended'], true) ? strtolower($data['status']) : 'active',
                        sanitize($data['phone'] ?? ''),
                    ]
                );
                $imported++;
            }
        }
        fclose($handle);
        flash('success', "Imported {$imported} row(s).");
        RedirectHelper::afterPost('/import-services.php');
    }
}
