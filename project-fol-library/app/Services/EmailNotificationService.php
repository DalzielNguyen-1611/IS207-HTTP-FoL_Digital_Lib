<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

/**
 * Quản lý Thông báo nội bộ (thong_bao) và Hàng đợi Email tự động (lich_su_email - Outbox Pattern)
 * Hỗ trợ retry, chống gửi trùng và không làm rollback giao dịch mượn/trả khi lỗi email
 */
class EmailNotificationService
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Tạo thông báo trên hệ thống web (chuông thông báo)
     */
    public function createNotification(
        int $userId,
        string $title,
        string $content,
        string $type = 'HeThong',
        ?string $link = null
    ): int {
        try {
            $stmt = $this->db->prepare(
                "INSERT INTO `thong_bao` (`id_nguoi_dung`, `tieu_de`, `noi_dung`, `loai`, `lien_ket`, `da_doc`, `created_at`)
                 VALUES (:user_id, :title, :content, :type, :link, 0, NOW())"
            );
            $stmt->execute([
                ':user_id' => $userId,
                ':title' => $title,
                ':content' => $content,
                ':type' => $type,
                ':link' => $link,
            ]);
            return (int)$this->db->lastInsertId();
        } catch (Throwable $e) {
            error_log("[EmailNotificationService] Lỗi tạo thông báo: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Thêm email vào hàng đợi gửi tự động (Outbox Queue)
     */
    public function queueLibraryEmail(
        string $email, ?string $name, string $subject, string $content, string $type, int $reference
    ): int {
        $reader = htmlspecialchars(trim((string)$name) ?: 'bạn đọc', ENT_QUOTES, 'UTF-8');
        $html = "<p>Chào <strong>{$reader}</strong>,</p>\n" . $content
            . "\n<p>Trân trọng,</p>\n<p><strong>Thư viện Khoa Văn học – FoL</strong></p>";
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
        return $this->enqueueEmail($email, $name, '[Thư viện Khoa Văn học] ' . $subject, $html, $type, $reference, $text);
    }

    public function enqueueEmail(
        string $toEmail,
        ?string $toName,
        string $subject,
        string $htmlBody,
        string $type,
        ?int $referenceId = null,
        ?string $textBody = null
    ): int {
        try {
            $stmt = $this->db->prepare(
                "INSERT INTO `lich_su_email` 
                 (`email_nguoi_nhan`, `ten_nguoi_nhan`, `tieu_de`, `noi_dung_html`, `noi_dung_text`, `loai_email`, `id_tham_chieu`, `trang_thai`, `so_lan_thu`, `thoi_gian_tao`, `thoi_gian_thu_tiep_theo`)
                 VALUES (:email, :name, :subject, :html, :text, :type, :ref_id, 'ChoGui', 0, NOW(), NOW())"
            );
            $stmt->execute([
                ':email' => $toEmail,
                ':name' => $toName,
                ':subject' => $subject,
                ':html' => $htmlBody,
                ':text' => $textBody ?: strip_tags($htmlBody),
                ':type' => $type,
                ':ref_id' => $referenceId,
            ]);
            return (int)$this->db->lastInsertId();
        } catch (Throwable $e) {
            error_log("[EmailNotificationService] Lỗi enqueue email: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Lấy danh sách thông báo của người dùng
     */
    public function getUserNotifications(int $userId, int $limit = 20): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM `thong_bao` 
             WHERE `id_nguoi_dung` = :user_id 
             ORDER BY `created_at` DESC 
             LIMIT :limit"
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Đánh dấu thông báo đã đọc
     */
    public function markAsRead(int $notificationId, int $userId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE `thong_bao` 
             SET `da_doc` = 1, `thoi_gian_doc` = NOW() 
             WHERE `id` = :id AND `id_nguoi_dung` = :user_id"
        );
        return $stmt->execute([':id' => $notificationId, ':user_id' => $userId]);
    }

    /**
     * Xử lý hàng đợi email (Worker chạy ngầm hoặc qua cron)
     */
    public function processQueue(int $batchSize = 20): array
    {
        $processed = 0;
        $failed = 0;

        $stmt = $this->db->prepare(
            "SELECT * FROM `lich_su_email` 
             WHERE `trang_thai` IN ('ChoGui', 'DangGui') 
               AND (`thoi_gian_thu_tiep_theo` IS NULL OR `thoi_gian_thu_tiep_theo` <= NOW())
               AND `so_lan_thu` < `so_lan_thu_toi_da`
             ORDER BY `thoi_gian_tao` ASC 
             LIMIT :limit"
        );
        $stmt->bindValue(':limit', $batchSize, PDO::PARAM_INT);
        $stmt->execute();
        $emails = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($emails as $email) {
            $id = (int)$email['id'];
            $attempts = (int)$email['so_lan_thu'] + 1;

            // Đánh dấu đang gửi
            $this->db->prepare("UPDATE `lich_su_email` SET `trang_thai` = 'DangGui', `so_lan_thu` = :att WHERE `id` = :id")
                     ->execute([':att' => $attempts, ':id' => $id]);

            $sendResult = $this->deliverEmail($email);

            if ($sendResult['success']) {
                $this->db->prepare(
                    "UPDATE `lich_su_email` 
                     SET `trang_thai` = 'ThanhCong', `thoi_gian_gui` = NOW(), `loi_cuoi` = NULL 
                     WHERE `id` = :id"
                )->execute([':id' => $id]);
                $processed++;
            } else {
                $failed++;
                $nextRetry = ($attempts < (int)$email['so_lan_thu_toi_da'])
                    ? date('Y-m-d H:i:s', time() + ($attempts * 120)) // Exponential backoff: 2m, 4m, 6m
                    : null;
                $finalStatus = ($attempts >= (int)$email['so_lan_thu_toi_da']) ? 'ThatBai' : 'ChoGui';

                $this->db->prepare(
                    "UPDATE `lich_su_email` 
                     SET `trang_thai` = :status, `thoi_gian_thu_tiep_theo` = :next_retry, `loi_cuoi` = :err 
                     WHERE `id` = :id"
                )->execute([
                    ':status' => $finalStatus,
                    ':next_retry' => $nextRetry,
                    ':err' => $sendResult['error'] ?? 'Lỗi không xác định',
                    ':id' => $id,
                ]);
            }
        }

        return ['processed' => $processed, 'failed' => $failed, 'total_scanned' => count($emails)];
    }

    /**
     * Vận chuyển email thực tế:
     * Hỗ trợ chuẩn SMTP Socket (SSL/TLS, AUTH LOGIN, UTF-8 MIME) kết nối Gmail, Outlook, SendGrid,...
     * Nếu chưa điền SMTP_HOST hoặc SMTP_USER trong .env, tự động chuyển về chế độ Mock an toàn.
     */
    private function deliverEmail(array $email): array
    {
        $smtpHost = $_ENV['SMTP_HOST'] ?? getenv('SMTP_HOST') ?: '';
        $smtpPort = (int)($_ENV['SMTP_PORT'] ?? getenv('SMTP_PORT') ?: 587);
        $smtpUser = trim((string)($_ENV['SMTP_USER'] ?? getenv('SMTP_USER') ?: ''));
        $smtpPass = str_replace(' ', '', trim((string)($_ENV['SMTP_PASS'] ?? getenv('SMTP_PASS') ?: '')));
        $smtpFrom = $_ENV['SMTP_FROM'] ?? getenv('SMTP_FROM') ?: ($smtpUser ?: 'no-reply@fol-library.ussh.edu.vn');
        $smtpFromName = $_ENV['SMTP_FROM_NAME'] ?? getenv('SMTP_FROM_NAME') ?: 'Thư viện Khoa Văn học - FoL';

        if (empty($smtpHost) || empty($smtpUser)) {
            // Môi trường Local / Dev chưa cấu hình SMTP: Ghi log giả lập thành công để không chặn workflow
            error_log(sprintf(
                "[SMTP Mock] Đã xếp hàng email tới <%s> | Tiêu đề: '%s' | Loại: %s",
                $email['email_nguoi_nhan'],
                $email['tieu_de'],
                $email['loai_email']
            ));
            return ['success' => true, 'mock' => true];
        }

        try {
            $context = stream_context_create([
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true,
                ]
            ]);

            $isSSL = ($smtpPort === 465);
            $hostTarget = $isSSL ? "ssl://{$smtpHost}" : $smtpHost;
            $socket = @stream_socket_client("{$hostTarget}:{$smtpPort}", $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $context);
            if (!$socket) {
                return ['success' => false, 'error' => "Không thể kết nối máy chủ SMTP {$smtpHost}:{$smtpPort} - {$errstr} ({$errno})"];
            }

            stream_set_timeout($socket, 10);
            $this->readSmtpResponse($socket, [220]);

            $this->sendSmtpCommand($socket, "EHLO " . (gethostname() ?: 'localhost'), [250]);

            if ($smtpPort === 587) {
                $this->sendSmtpCommand($socket, "STARTTLS", [220]);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    fclose($socket);
                    return ['success' => false, 'error' => 'Khởi tạo STARTTLS thất bại với SMTP server'];
                }
                $this->sendSmtpCommand($socket, "EHLO " . (gethostname() ?: 'localhost'), [250]);
            }

            if (!empty($smtpUser) && !empty($smtpPass)) {
                $this->sendSmtpCommand($socket, "AUTH LOGIN", [334]);
                $this->sendSmtpCommand($socket, base64_encode($smtpUser), [334]);
                $this->sendSmtpCommand($socket, base64_encode($smtpPass), [235]);
            }

            $this->sendSmtpCommand($socket, "MAIL FROM: <{$smtpFrom}>", [250]);
            $this->sendSmtpCommand($socket, "RCPT TO: <{$email['email_nguoi_nhan']}>", [250, 251]);
            $this->sendSmtpCommand($socket, "DATA", [354]);

            $encodedSubject = '=?UTF-8?B?' . base64_encode($email['tieu_de']) . '?=';
            $encodedFromName = '=?UTF-8?B?' . base64_encode($smtpFromName) . '?=';
            $headers = [
                "MIME-Version: 1.0",
                "Content-Type: text/html; charset=UTF-8",
                "Content-Transfer-Encoding: base64",
                "From: {$encodedFromName} <{$smtpFrom}>",
                "To: <{$email['email_nguoi_nhan']}>",
                "Subject: {$encodedSubject}",
                "Date: " . date('r'),
                "X-Mailer: FoL-Digital-Library-Mailer/1.0"
            ];

            $bodyPayload = chunk_split(base64_encode($email['noi_dung_html'] ?: $email['noi_dung_text']));
            $dataMessage = implode("\r\n", $headers) . "\r\n\r\n" . $bodyPayload . "\r\n.";

            $this->sendSmtpCommand($socket, $dataMessage, [250]);
            $this->sendSmtpCommand($socket, "QUIT", [221]);
            fclose($socket);

            return ['success' => true];
        } catch (Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    private function sendSmtpCommand($socket, string $command, array $expectedCodes = []): string
    {
        fputs($socket, $command . "\r\n");
        return $this->readSmtpResponse($socket, $expectedCodes);
    }

    private function readSmtpResponse($socket, array $expectedCodes = []): string
    {
        $response = '';
        while ($line = fgets($socket, 515)) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }

        $code = (int)substr($response, 0, 3);
        if (!empty($expectedCodes) && !in_array($code, $expectedCodes, true)) {
            throw new \RuntimeException("SMTP phản hồi mã lỗi {$code}: " . trim($response));
        }

        return $response;
    }
}

