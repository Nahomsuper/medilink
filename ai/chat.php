<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/ai.php';
$pageTitle = 'AI Assistant';

$uid = currentUserId();
$role = currentRole();

$conversations = db_all('SELECT * FROM ai_conversations WHERE user_id = ? ORDER BY updated_at DESC LIMIT 30', 'i', [$uid]);
$cid = (int) getv('c', 0);
$current = null;
if ($cid) {
    foreach ($conversations as $c) { if ((int)$c['id'] === $cid) { $current = $c; break; } }
    if (!$current) { setFlash('error', 'Conversation not found.'); go('ai/chat.php'); }
} elseif ($conversations) {
    $current = $conversations[0];
}
$messages = $current ? db_all('SELECT * FROM ai_messages WHERE conversation_id = ? ORDER BY id ASC', 'i', [(int)$current['id']]) : [];

$quick = [
    'patient' => ['Summarize my medical history', 'What appointments do I have?', 'I have a headache, what should I do?', 'Book a check-up next week'],
    'receptionist' => ['Show appointments for today', 'Find the last record for John', 'Who was registered yesterday?', 'Book an appointment for Anna'],
    'doctor' => ['Show my upcoming appointments', 'Create a session titled Follow-Up Clinic tomorrow 10:00 to 12:00 for 4 patients', 'Summarize my last medical records', 'Which patients did I see this month?'],
    'admin' => ['Give me today\'s hospital status', 'How many appointments are pending?', 'Show recent activity', 'Which departments do we have?'],
];
$bodyClass = 'chat-page';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-heading"><div><h1>MediLink AI Assistant</h1><p>Ask about your records, appointments, hospital status or first-aid guidance.</p></div><span class="badge bg-primary-soft text-primary"><i class="bi bi-stars me-1"></i>Powered by Gemini 3.5</span></div>

<div class="chat-shell card card-ml">
  <aside class="chat-sidebar">
    <div class="chat-sidebar-head">
      <span class="chat-sidebar-title">Conversations</span>
      <button class="chat-sidebar-close d-md-none" type="button" data-chat-close aria-label="Close conversations"><i class="bi bi-x-lg"></i></button>
    </div>
    <form method="post" action="<?= e(url('ajax/chat.php')) ?>" class="mb-3">
      <?= csrfField() ?><input type="hidden" name="op" value="new">
      <button class="btn btn-primary btn-sm w-100"><i class="bi bi-plus-lg me-1"></i>New conversation</button>
    </form>
    <div class="chat-conv-list">
      <?php if (!$conversations): ?><div class="text-muted small text-center py-4">No conversations yet</div><?php endif; ?>
      <?php foreach ($conversations as $c): ?>
        <a href="<?= e(url('ai/chat.php?c=' . $c['id'])) ?>" class="chat-conv-item <?= ($current && $current['id'] === $c['id']) ? 'active' : '' ?>">
          <i class="bi bi-chat-dots me-2"></i><span class="text-truncate"><?= e($c['title'] ?: 'New chat') ?></span>
          <small><?= e(formatDate($c['updated_at'], 'M d')) ?></small>
        </a>
      <?php endforeach; ?>
    </div>
    <div class="chat-sidebar-note"><i class="bi bi-shield-lock me-1"></i>Chats are private to your account.</div>
  </aside>
  <section class="chat-main">
    <header class="chat-header">
      <div class="chat-header-left">
        <button class="chat-history-toggle d-md-none" type="button" data-chat-open aria-label="Show conversations"><i class="bi bi-chat-dots"></i></button>
        <div class="text-truncate"><strong><?= e($current['title'] ?? 'New conversation') ?></strong><div class="section-subtitle text-truncate"><?= e(ucfirst($role)) ?> workspace · answers are based on your account data</div></div>
      </div>
      <span class="chat-status d-none d-sm-inline-flex">Online</span>
      <?php if ($current): ?><form method="post" action="<?= e(url('ajax/chat.php')) ?>"><?= csrfField() ?><input type="hidden" name="op" value="delete"><input type="hidden" name="id" value="<?= (int)$current['id'] ?>"><button class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this conversation?')"><i class="bi bi-trash3"></i></button></form><?php endif; ?>
    </header>
    <div class="chat-messages" id="chatMessages">
      <?php if (!$messages): ?>
        <div class="chat-empty"><div class="chat-bot-icon"><i class="bi bi-stars"></i></div><h6>How can I help today?</h6><p>Ask me anything about your MediLink account, records or appointments.</p></div>
      <?php else: ?>
        <?php foreach ($messages as $m): ?>
          <div class="chat-row <?= $m['sender'] === 'user' ? 'user' : 'assistant' ?>">
            <?php if ($m['sender'] === 'user'): ?>
              <div class="chat-avatar user"><?= e(initials((string)($userRow['name'] ?? 'You'))) ?></div>
            <?php else: ?>
              <div class="chat-avatar assistant"><i class="bi bi-stars"></i></div>
            <?php endif; ?>
            <div class="chat-bubble"><?= aiMarkdown((string)$m['message']) ?>
              <?php $links = json_decode((string)($m['links'] ?? ''), true); if (is_array($links) && $links): ?>
                <div class="chat-links"><?php foreach ($links as $l): $safe = safeAiUrl((string)($l['url'] ?? '')); if ($safe): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url($safe)) ?>"><i class="bi bi-box-arrow-up-right me-1"></i><?= e($l['label'] ?? 'Open page') ?></a><?php endif; endforeach; ?></div>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
    <div class="chat-quick" id="quickPrompts">
      <?php foreach ($quick[$role] ?? [] as $q): ?><button type="button" class="quick-chip" data-prompt="<?= e($q) ?>"><?= e($q) ?></button><?php endforeach; ?>
    </div>
    <form class="chat-composer" id="chatForm" action="<?= e(url('ajax/chat.php')) ?>" method="post" autocomplete="off">
      <?= csrfField() ?><input type="hidden" name="op" value="send"><input type="hidden" name="conversation_id" value="<?= $current ? (int)$current['id'] : 0 ?>">
      <textarea name="message" id="chatInput" rows="1" placeholder="Type your message..." maxlength="2000" required></textarea>
      <button type="submit" class="btn btn-primary" id="chatSend"><i class="bi bi-send-fill"></i></button>
    </form>
  </section>
</div>
<?php
$pageScripts = '<script src="' . e(url('assets/js/chat.js')) . '"></script>';
require_once __DIR__ . '/../includes/footer.php';
