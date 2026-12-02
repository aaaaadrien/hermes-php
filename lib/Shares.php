<?php
/**
 * Shares
 * =============================
 * View-only sharing of a conversation.
 *
 * A share is an opaque 128-bit token (32 lowercase hex characters) that
 * grants read-only access to a conversation through a public page
 * (/share/<token>). The owner can revoke the share at any time;
 * revocation is a soft delete (the row is kept with revoked_at set,
 * for history) and takes effect immediately.
 *
 * Rules:
 *  - one active share per conversation;
 *  - only the owner of the conversation can create/revoke it;
 *  - the public payload never includes audio_b64, amphore_id, or the
 *    owner identity;
 *  - ephemeral conversations have no row, hence nothing to share.
 */

declare(strict_types=1);

namespace Hermes;

class Shares
{
    /** Token format: 32 lowercase hex characters (128 bits). */
    public const TOKEN_REGEX = '/^[a-f0-9]{32}$/';

    /**
     * Creates a share for the user's conversation and returns its token.
     *
     * @return array{0:bool, 1:string, 2:string} [ok, message, token]
     */
    public static function create(int $conversationId, int $userId): array
    {
        $con = Database::pdo();

        // The conversation must exist and belong to the user.
        $stmt = $con->prepare("SELECT id FROM conversations WHERE id = ? AND user_id = ?");
        $stmt->execute([$conversationId, $userId]);
        if ($stmt->fetch() === false) {
            return [false, Lang::t('conv.not_found'), ''];
        }

        // One active share per conversation.
        $stmt = $con->prepare("SELECT id FROM shares WHERE conversation_id = ? AND revoked_at IS NULL");
        $stmt->execute([$conversationId]);
        if ($stmt->fetch() !== false) {
            return [false, Lang::t('share.already_active'), ''];
        }

        $token = bin2hex(random_bytes(16));
        $stmt = $con->prepare(
            "INSERT INTO shares (conversation_id, owner_id, token, created_at)
             VALUES (?, ?, ?, ?)"
        );
        $stmt->execute([$conversationId, $userId, $token, time()]);
        return [true, Lang::t('share.created'), $token];
    }

    /**
     * Returns the active share of a conversation (if it belongs to the
     * user), or null.
     *
     * @return array{token:string, created_at:int}|null
     */
    public static function get(int $conversationId, int $userId): ?array
    {
        $con = Database::pdo();
        $stmt = $con->prepare(
            "SELECT s.token, s.created_at
             FROM shares s
             JOIN conversations c ON c.id = s.conversation_id
             WHERE s.conversation_id = ? AND c.user_id = ? AND s.revoked_at IS NULL"
        );
        $stmt->execute([$conversationId, $userId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        return ['token' => (string) $row['token'], 'created_at' => (int) $row['created_at']];
    }

    /**
     * Revokes the active share of a conversation (soft delete).
     *
     * @return array{0:bool, 1:string}
     */
    public static function revoke(int $conversationId, int $userId): array
    {
        $con = Database::pdo();
        $stmt = $con->prepare(
            "UPDATE shares
             SET revoked_at = ?
             WHERE conversation_id = ?
               AND revoked_at IS NULL
               AND conversation_id IN (SELECT id FROM conversations WHERE user_id = ?)"
        );
        $stmt->execute([time(), $conversationId, $userId]);
        return $stmt->rowCount() > 0
            ? [true, Lang::t('share.revoked')]
            : [false, Lang::t('share.not_found')];
    }

    /**
     * Loads a shared conversation by token (public, view-only).
     *
     * Returns null when the token is malformed, unknown, revoked, or the
     * conversation no longer exists. The payload never includes
     * audio_b64, amphore_id, or the owner identity.
     *
     * @return array{title:string, created_at:int, updated_at:int, messages:list<array<string,mixed>>}|null
     */
    public static function loadByToken(string $token): ?array
    {
        if (!preg_match(self::TOKEN_REGEX, $token)) {
            return null;
        }
        $con = Database::pdo();
        $stmt = $con->prepare(
            "SELECT s.conversation_id, c.titre, c.created_at, c.updated_at
             FROM shares s
             JOIN conversations c ON c.id = s.conversation_id
             WHERE s.token = ? AND s.revoked_at IS NULL"
        );
        $stmt->execute([$token]);
        $conv = $stmt->fetch();
        if ($conv === false) {
            return null;
        }

        $conversationId = (int) $conv['conversation_id'];
        $stmt = $con->prepare(
            "SELECT id, role, content, created_at, pieces_jointes, meta
             FROM messages
             WHERE conversation_id = ?
             ORDER BY id ASC"
        );
        $stmt->execute([$conversationId]);
        $messages = array_map(function ($row) {
            $pj = json_decode((string) $row['pieces_jointes'], true);
            $meta = json_decode((string) $row['meta'], true);
            return [
                'id' => (int) $row['id'],
                'role' => (string) $row['role'],
                'content' => (string) $row['content'],
                'created_at' => (int) $row['created_at'],
                'attachments' => is_array($pj) ? $pj : [],
                'meta' => is_array($meta) ? $meta : [],
            ];
        }, $stmt->fetchAll());

        return [
            'title' => (string) $conv['titre'],
            'created_at' => (int) $conv['created_at'],
            'updated_at' => (int) $conv['updated_at'],
            'messages' => $messages,
        ];
    }
}
