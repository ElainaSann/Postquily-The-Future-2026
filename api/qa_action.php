<?php
declare(strict_types=1);

require __DIR__ . '/../includes/config.php';
require __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

requirePostMethod();
$jsonPayload = readJsonInput();
$uid = requireAuthUser();
requireCsrfRequest($jsonPayload);

$input = is_array($jsonPayload) ? array_merge($_POST, $jsonPayload) : $_POST;

$action = trim((string)($input['action'] ?? ''));
$postId = (int)($input['post_id'] ?? 0);

if ($postId <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'ID Post tidak valid.']);
    exit;
}

// Fetch post
$stmt = $db->prepare('SELECT id, user_id, content, is_qa, qa_status, qa_solution_id FROM posts WHERE id = :id LIMIT 1');
$stmt->bindValue(':id', $postId, SQLITE3_INTEGER);
$post = $stmt->execute()?->fetchArray(SQLITE3_ASSOC);

if (!$post) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Postingan tidak ditemukan.']);
    exit;
}

// Only post owner can perform Q&A management actions
if ((int)$post['user_id'] !== $uid) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Hanya pembuat pertanyaan yang dapat melakukan tindakan ini.']);
    exit;
}

if ($action === 'mark_solution') {
    $commentId = (int)($input['comment_id'] ?? 0);
    $isSolution = !empty($input['is_solution']) ? 1 : 0;

    if ($commentId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'ID Jawaban tidak valid.']);
        exit;
    }

    // Verify comment belongs to this post
    $cStmt = $db->prepare('SELECT id, post_id, user_id FROM comments WHERE id = :cid AND post_id = :pid LIMIT 1');
    $cStmt->bindValue(':cid', $commentId, SQLITE3_INTEGER);
    $cStmt->bindValue(':pid', $postId, SQLITE3_INTEGER);
    $comment = $cStmt->execute()?->fetchArray(SQLITE3_ASSOC);

    if (!$comment) {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Jawaban tidak ditemukan pada pertanyaan ini.']);
        exit;
    }

    if ($isSolution === 1) {
        // Reset any other solution on this post
        $rStmt = $db->prepare('UPDATE comments SET is_solution = 0 WHERE post_id = :pid');
        $rStmt->bindValue(':pid', $postId, SQLITE3_INTEGER);
        $rStmt->execute();

        // Mark this comment as solution
        $sStmt = $db->prepare('UPDATE comments SET is_solution = 1 WHERE id = :cid');
        $sStmt->bindValue(':cid', $commentId, SQLITE3_INTEGER);
        $sStmt->execute();

        // Update post status to 'solved' and store qa_solution_id
        $pUp = $db->prepare("UPDATE posts SET qa_status = 'solved', qa_solution_id = :cid, is_qa = 1 WHERE id = :pid");
        $pUp->bindValue(':cid', $commentId, SQLITE3_INTEGER);
        $pUp->bindValue(':pid', $postId, SQLITE3_INTEGER);
        $pUp->execute();

        // Notify answerer
        $ansUserId = (int)$comment['user_id'];
        if ($ansUserId > 0 && $ansUserId !== $uid) {
            $postNotifUrl = function_exists('buildPostUrlById') ? buildPostUrlById($db, $postId, '../') : "../post/?id=$postId";
            sendNotification($db, $ansUserId, $uid, 'info',
                "@{$_SESSION['username']} menandai jawaban kamu sebagai Solusi Terpilih!",
                $postNotifUrl
            );
        }

        echo json_encode([
            'status' => 'ok',
            'success' => true,
            'is_solution' => 1,
            'qa_status' => 'solved',
            'comment_id' => $commentId,
            'message' => 'Jawaban berhasil ditandai sebagai solusi!'
        ]);
        exit;
    } else {
        // Unmark this comment as solution
        $uStmt = $db->prepare('UPDATE comments SET is_solution = 0 WHERE id = :cid');
        $uStmt->bindValue(':cid', $commentId, SQLITE3_INTEGER);
        $uStmt->execute();

        // Check if there are other solutions
        $chkSol = $db->prepare('SELECT id FROM comments WHERE post_id = :pid AND is_solution = 1 LIMIT 1');
        $chkSol->bindValue(':pid', $postId, SQLITE3_INTEGER);
        $hasOther = $chkSol->execute()?->fetchArray(SQLITE3_ASSOC);

        $newStatus = $hasOther ? 'solved' : 'open';
        $newSolId = $hasOther ? (int)$hasOther['id'] : null;

        $pUp = $db->prepare('UPDATE posts SET qa_status = :st, qa_solution_id = :sid WHERE id = :pid');
        $pUp->bindValue(':st', $newStatus, SQLITE3_TEXT);
        $pUp->bindValue(':sid', $newSolId, $newSolId === null ? SQLITE3_NULL : SQLITE3_INTEGER);
        $pUp->bindValue(':pid', $postId, SQLITE3_INTEGER);
        $pUp->execute();

        echo json_encode([
            'status' => 'ok',
            'success' => true,
            'is_solution' => 0,
            'qa_status' => $newStatus,
            'comment_id' => $commentId,
            'message' => 'Tanda solusi berhasil dibatalkan.'
        ]);
        exit;
    }
} elseif ($action === 'toggle_status') {
    $newStatus = strtolower(trim((string)($input['status'] ?? 'open')));
    if (!in_array($newStatus, ['open', 'closed'], true)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Status tidak valid.']);
        exit;
    }

    if ($newStatus === 'open') {
        // Check if there is an existing solution on this post
        $chkSol = $db->prepare('SELECT id FROM comments WHERE post_id = :pid AND is_solution = 1 LIMIT 1');
        $chkSol->bindValue(':pid', $postId, SQLITE3_INTEGER);
        $hasSol = $chkSol->execute()?->fetchArray(SQLITE3_ASSOC);
        $actualStatus = $hasSol ? 'solved' : 'open';
        $solId = $hasSol ? (int)$hasSol['id'] : null;

        $up = $db->prepare('UPDATE posts SET qa_status = :st, is_qa = 1, qa_solution_id = :sid WHERE id = :pid');
        $up->bindValue(':st', $actualStatus, SQLITE3_TEXT);
        $up->bindValue(':sid', $solId, $solId === null ? SQLITE3_NULL : SQLITE3_INTEGER);
        $up->bindValue(':pid', $postId, SQLITE3_INTEGER);
        $up->execute();

        echo json_encode([
            'status' => 'ok',
            'success' => true,
            'qa_status' => $actualStatus,
            'message' => 'Pertanyaan berhasil dibuka kembali.'
        ]);
        exit;
    } else {
        // Close question
        $up = $db->prepare("UPDATE posts SET qa_status = 'closed', is_qa = 1 WHERE id = :pid");
        $up->bindValue(':pid', $postId, SQLITE3_INTEGER);
        $up->execute();

        echo json_encode([
            'status' => 'ok',
            'success' => true,
            'qa_status' => 'closed',
            'message' => 'Pertanyaan berhasil ditutup.'
        ]);
        exit;
    }
}

http_response_code(400);
echo json_encode(['status' => 'error', 'message' => 'Aksi tidak dikenal.']);
exit;
