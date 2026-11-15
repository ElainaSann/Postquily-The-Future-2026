<?php
declare(strict_types=1);

require __DIR__ . '/../includes/config.php';
require __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

requirePostMethod();
$jsonPayload = readJsonInput();
$uid = requireAuthUser();
requireCsrfRequest($jsonPayload);

$postId = (int)($_POST['post_id'] ?? ($jsonPayload['post_id'] ?? 0));
$content = (string)($_POST['content'] ?? ($jsonPayload['content'] ?? ''));

$res = updatePostContent($db, $uid, $postId, $content);
if (empty($res['success'])) {
    http_response_code((int)($res['http'] ?? 400));
    echo json_encode($res);
    exit;
}

$rp = '../';
$res['rendered_html'] = nl2br(hashtagify($res['content'], $rp));
echo json_encode($res);
