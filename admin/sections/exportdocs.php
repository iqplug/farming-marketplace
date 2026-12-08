<?php
// v13 C6: check export documents. A product is export-ready for a destination only with an approved, in-date
// phytosanitary certificate and certificate of origin for it.
$exRows = dbTableExists('export_documents') ? \IqpBox\Services\ExportService::pending() : [];
?>
<div class="page-title">🚢 Export documents</div>
<p style="color:#5E655C;font-size:13px;margin-top:-8px">Open each document, check the issuer (for example NAQS for phytosanitary certificates), the product, the destination and the date, then approve or reject with a note the seller will see.</p>
<div class="card" style="padding:0;overflow-x:auto"><table><thead><tr><th>When</th><th>Seller</th><th>Product</th><th>For</th><th>Document</th><th>Expires</th><th>Status</th></tr></thead><tbody>
<?php if (!$exRows): ?><tr><td colspan="7" style="color:#5E655C">No export documents yet.</td></tr><?php endif; ?>
<?php foreach ($exRows as $d): ?><tr><td style="font-size:12px"><?= h($d['created_at']) ?></td><td><?= h($d['seller']) ?></td><td><?= h($d['product']) ?></td><td><?= h($d['destination']) ?></td>
  <td><a href="/api/export.php?action=file&id=<?= (int)$d['id'] ?>" target="_blank" rel="noopener"><?= h(\IqpBox\Services\ExportService::TYPES[$d['doc_type']] ?? $d['doc_type']) ?></a></td><td><?= h((string)$d['expires_on']) ?></td>
  <td><?php if ($d['status'] === 'pending'): ?><form method="POST" style="margin:0;display:flex;gap:4px"><?= csrfField() ?><input type="hidden" name="act" value="export_review"/><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"/>
      <input name="note" placeholder="Note for the seller" aria-label="Note" style="width:150px;padding:6px"/><button class="btn btn-green btn-sm" name="status" value="approved">Approve</button><button class="btn btn-red btn-sm" name="status" value="rejected">Reject</button></form>
    <?php else: ?><span class="badge <?= $d['status'] === 'approved' ? 'badge-green' : 'badge-red' ?>"><?= h($d['status']) ?></span> <?= h((string)$d['note']) ?><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div>
