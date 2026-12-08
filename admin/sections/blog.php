<?php
// Admin section: blog (posts shown at /blog and /blog/<address>). Included by admin/index.php.
$editId = (int)($_GET['edit'] ?? 0);
$isNew = isset($_GET['new']);
$posts = dbTableExists('blog_posts') ? \DB::fetchAll('SELECT id, slug, title, status, published_at, updated_at FROM blog_posts ORDER BY COALESCE(published_at, created_at) DESC') : [];
$post = $editId ? \DB::fetch('SELECT * FROM blog_posts WHERE id = ?', [$editId]) : null;
?>
<div class="page-title">Blog</div>
<?php if (!dbTableExists('blog_posts')): ?>
  <div class="card empty">The blog table is missing. Run <code>php scripts/install_db.php</code> once to add it.</div>
<?php elseif ($post || $isNew): ?>
  <div class="card">
    <form method="POST" class="stack">
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="act" value="blog_save">
      <input type="hidden" name="blog_id" value="<?= (int)($post['id'] ?? 0) ?>">
      <label>Title <input class="form-input" name="title" required minlength="4" maxlength="200" value="<?= h($post['title'] ?? '') ?>"></label>
      <label>Address <span class="hint">/blog/… (leave empty to make it from the title)</span> <input class="form-input" name="slug" maxlength="160" pattern="[a-z0-9-]*" value="<?= h($post['slug'] ?? '') ?>"></label>
      <label>Summary <span class="hint">one or two sentences, shown in lists and search results</span> <textarea class="form-input" name="excerpt" rows="2" maxlength="400"><?= h($post['excerpt'] ?? '') ?></textarea></label>
      <label>Text <span class="hint">leave an empty line between paragraphs</span> <textarea class="form-input" name="body" rows="14" required minlength="40"><?= h($post['body'] ?? '') ?></textarea></label>
      <label>Category <input class="form-input" name="category" maxlength="60" value="<?= h($post['category'] ?? 'Guides') ?>"></label>
      <label>Status <select class="form-input" name="status"><option value="draft"<?= ($post['status'] ?? 'draft') === 'draft' ? ' selected' : '' ?>>Draft (not shown)</option><option value="published"<?= ($post['status'] ?? '') === 'published' ? ' selected' : '' ?>>Published</option></select></label>
      <div class="row"><button class="btn btn-green">Save</button> <a class="btn btn-outline" href="?section=blog">Cancel</a></div>
    </form>
    <?php if ($post): ?>
    <form method="POST" onsubmit="return confirm('Delete this post?')" style="margin-top:12px">
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><input type="hidden" name="act" value="blog_delete"><input type="hidden" name="blog_id" value="<?= (int)$post['id'] ?>">
      <button class="btn btn-danger btn-sm">Delete post</button>
    </form>
    <?php endif; ?>
  </div>
<?php else: ?>
  <p style="margin-bottom:12px"><a class="btn btn-green" href="?section=blog&amp;new=1">New post</a></p>
  <?php if (!$posts): ?>
    <div class="card empty">No posts yet. Write the first one with “New post”.</div>
  <?php else: ?>
  <div class="card table-wrap"><table>
    <thead><tr><th>Title</th><th>Status</th><th>Published</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($posts as $bp): ?>
      <tr>
        <td><?= h($bp['title']) ?><br><small class="hint">/blog/<?= h($bp['slug']) ?></small></td>
        <td><span class="badge <?= $bp['status'] === 'published' ? 'badge-green' : 'badge-gray' ?>"><?= $bp['status'] === 'published' ? 'Published' : 'Draft' ?></span></td>
        <td><?= $bp['published_at'] ? h(date('j M Y', strtotime($bp['published_at']))) : '—' ?></td>
        <td><a class="btn btn-outline btn-sm" href="?section=blog&amp;edit=<?= (int)$bp['id'] ?>">Edit</a><?php if ($bp['status'] === 'published'): ?> <a class="btn btn-outline btn-sm" href="/blog/<?= h($bp['slug']) ?>" target="_blank" rel="noopener">View</a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
<?php endif; ?>
<?php
