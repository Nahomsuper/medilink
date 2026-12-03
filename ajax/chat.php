<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/ai.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    echo json_encode(['ok' => false, 'error' => 'Invalid request.']);
    exit;
}
if (!csrfValid()) {
    echo json_encode(['ok' => false, 'error' => 'Your session expired. Reload the page and try again.']);
    exit;
}

$uid = currentUserId();
$role = currentRole();
$op = (string) post('op', '');

if ($op === 'new') {
    db_exec('INSERT INTO ai_conversations (user_id, role, title) VALUES (?, ?, "New chat")', 'is', [$uid, $role]);
    $id = (int) (db_one('SELECT MAX(id) AS id FROM ai_conversations WHERE user_id = ?', 'i', [$uid])['id'] ?? 0);
    go('ai/chat.php?c=' . $id);
}

if ($op === 'delete') {
    $id = (int) post('id', 0);
    db_exec('DELETE FROM ai_conversations WHERE id = ? AND user_id = ?', 'ii', [$id, $uid]);
    setFlash('success', 'Conversation deleted.');
    go('ai/chat.php');
}

if ($op !== 'send') {
    echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
    exit;
}

$cid = (int) post('conversation_id', 0);
if ($cid) {
    $conv = db_one('SELECT * FROM ai_conversations WHERE id = ? AND user_id = ?', 'ii', [$cid, $uid]);
    if (!$conv) { echo json_encode(['ok' => false, 'error' => 'Conversation not found.']); exit; }
} else {
    db_exec('INSERT INTO ai_conversations (user_id, role, title) VALUES (?, ?, "New chat")', 'is', [$uid, $role]);
    $cid = (int)(db_one('SELECT MAX(id) AS id FROM ai_conversations WHERE user_id = ?', 'i', [$uid])['id'] ?? 0);
}

$message = trim((string) post('message', ''));
if ($message === '' || mb_strlen($message) > 2000) {
    echo json_encode(['ok' => false, 'error' => 'Message must be between 1 and 2000 characters.']);
    exit;
}

aiSaveMessage($cid, 'user', $message);
$convRow = db_one('SELECT title FROM ai_conversations WHERE id = ?', 'i', [$cid]);
if ($convRow && $convRow['title'] === 'New chat') {
    db_exec('UPDATE ai_conversations SET title = ? WHERE id = ?', 'si', [mb_substr($message, 0, 60), $cid]);
}

$historyRows = array_reverse(db_all('SELECT sender, message FROM ai_messages WHERE conversation_id = ? ORDER BY id DESC LIMIT 12', 'i', [$cid]));
$system = aiSystemPrompt($role, aiBuildContext($role), (string)($_SESSION['user_name'] ?? 'User'));
$result = geminiGenerate($system, $message, $historyRows);

if (!$result['ok']) {
    $errorText = 'I could not complete that request. ' . ($result['error'] ?? '');
    aiSaveMessage($cid, 'assistant', $errorText);
    echo json_encode(['ok' => false, 'error' => $errorText]);
    exit;
}

$answer = trim((string)($result['text'] ?? ''));
$links = aiLinksFromText($answer, $role);
$suggestions = aiSuggestions($role);
$action = inferActionFromMessage($message, $role);
$actionResult = null;
if (is_array($action) && strtolower((string)($action['type'] ?? '')) !== 'none') {
    $actionResult = executeAiAction($action, $role);
    if (!$actionResult['ok']) {
        $answer .= "\n\n**Action not completed:** " . $actionResult['message'];
    } else {
        $answer .= "\n\n**Done:** " . $actionResult['message'];
        if (!empty($actionResult['link'])) { $links[] = ['label' => 'View details', 'url' => (string)$actionResult['link']]; }
    }
}
if ($answer === '') { $answer = 'I am sorry, I could not generate an answer. Please try again.'; }

aiSaveMessage($cid, 'assistant', $answer, $links);

echo json_encode([
    'ok' => true,
    'conversation_id' => $cid,
    'answer' => aiMarkdown($answer),
    'links' => $links,
    'suggestions' => $suggestions,
    'action' => $actionResult ? ['ok' => $actionResult['ok'], 'message' => $actionResult['message']] : null,
]);
