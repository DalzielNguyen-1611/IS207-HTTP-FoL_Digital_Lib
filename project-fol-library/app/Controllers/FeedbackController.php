<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Session;
use Throwable;

class FeedbackController
{
    private const ALLOWED_TYPES = ['book_request', 'reading_room', 'service', 'other'];

    public function submit(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        if (!Session::isAuthenticated() || Session::getUserId() === null) {
            http_response_code(401);
            echo json_encode([
                'success' => false,
                'message' => 'Vui lòng đăng nhập để gửi góp ý.'
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        $raw = file_get_contents('php://input');
        $input = json_decode($raw ?: '', true);
        if (!is_array($input)) {
            $input = $_POST;
        }

        $csrfToken = (string)($input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!Session::validateCsrfToken($csrfToken)) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.'
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        $type = trim((string)($input['type'] ?? ''));
        $title = trim((string)($input['title'] ?? ''));
        $content = trim((string)($input['content'] ?? ''));

        if (!in_array($type, self::ALLOWED_TYPES, true)) {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Chủ đề đóng góp không hợp lệ.'
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        if ($title === '' || mb_strlen($title) > 255) {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Tiêu đề ý kiến không được để trống và tối đa 255 ký tự.'
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        if ($content === '' || mb_strlen($content) > 5000) {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Nội dung chi tiết không được để trống và tối đa 5000 ký tự.'
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare(
                'INSERT INTO feedbacks (user_id, type, title, content) VALUES (:user_id, :type, :title, :content)'
            );
            $stmt->execute([
                'user_id' => Session::getUserId(),
                'type' => $type,
                'title' => $title,
                'content' => $content,
            ]);

            http_response_code(201);
            echo json_encode([
                'success' => true,
                'message' => 'Cảm ơn bạn đã gửi ý kiến đóng góp!'
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            error_log('Feedback submit error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Không thể lưu góp ý lúc này. Vui lòng thử lại sau.'
            ], JSON_UNESCAPED_UNICODE);
        }
    }
}

