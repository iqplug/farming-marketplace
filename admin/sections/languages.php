<?php
// v13 A5: a language is a draft until a native speaker has checked the words; tick it here once they have.
$lgChecked = array_filter(explode(',', (string)(\DB::fetch("SELECT setting_value v FROM app_settings WHERE setting_key='lang_checked'")['v'] ?? '')));
$lgAll = ['pcm' => 'Nigerian Pidgin', 'yo' => 'Yorùbá', 'ha' => 'Hausa', 'ig' => 'Igbo'];
?>
<div class="page-title">🗣️ Languages</div>
<p style="color:#5E655C;font-size:13px;margin-top:-8px">The site and Farm World show Pidgin, Yoruba, Hausa and Igbo for navigation and the main buttons. They are drafts written without a native speaker. Ask one to check the words in <code>src/app/05-i18n.js</code> and <code>world/js/i18n.js</code>, then tick the language so the picker stops saying "draft".</p>
<form method="POST" class="card"><?= csrfField() ?><input type="hidden" name="act" value="lang_checked"/>
  <?php foreach ($lgAll as $k => $n): ?><label style="display:block;margin:6px 0"><input type="checkbox" name="langs[]" value="<?= $k ?>" <?= in_array($k, $lgChecked, true) ? 'checked' : '' ?>/> <?= h($n) ?> checked by a native speaker</label><?php endforeach; ?>
  <button class="btn btn-green btn-sm">Save</button>
</form>
