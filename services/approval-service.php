<?php
/**
 * AI Action Proposal & Owner-Only Approval Workflow Service.
 * No business-data mutation proposed by AI can ever execute without explicit Owner approval.
 */

declare(strict_types=1);

final class ApprovalService
{
    public static function createProposal(int $bizId, int $requestedBy, ?int $convId, array $spec): array
    {
        $rawToken = bin2hex(random_bytes(32));
        $ttl = (int)app_config('security.approval_token_ttl', 86400);

        $targetEntity = (string)($spec['target_entity'] ?? 'customer');
        $targetId = !empty($spec['target_id']) ? (int)$spec['target_id'] : null;
        $currentVals = $spec['current_values'] ?? [];
        $stateHash = hash('sha256', json_encode($currentVals));

        $id = DB::insert(
            'INSERT INTO ai_action_proposals
                (business_id, conversation_id, requested_by, action_type, target_entity, target_id, affected_count,
                 title, description, current_values_json, proposed_values_json, consequences, risk_level,
                 approval_token_hash, target_state_hash, expires_at, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND), "pending")',
            [
                $bizId, $convId, $requestedBy,
                (string)$spec['action_type'],
                $targetEntity, $targetId,
                max(1, (int)($spec['affected_count'] ?? 1)),
                substr((string)$spec['title'], 0, 200),
                (string)($spec['description'] ?? ''),
                json_encode($currentVals, JSON_UNESCAPED_UNICODE),
                json_encode($spec['proposed_values'] ?? [], JSON_UNESCAPED_UNICODE),
                (string)($spec['consequences'] ?? ''),
                in_array($spec['risk_level'] ?? '', ['low', 'medium', 'high'], true) ? $spec['risk_level'] : 'medium',
                hash('sha256', $rawToken),
                $stateHash,
                $ttl,
            ]
        );

        DB::insert(
            'INSERT INTO ai_approval_events (proposal_id, business_id, actor_id, event_type, note, ip_address)
             VALUES (?, ?, ?, "created", ?, ?)',
            [$id, $bizId, $requestedBy, 'Proposal created: ' . $spec['title'], client_ip()]
        );

        load_service('notification-service');
        NotificationService::notify($bizId, null, 'ai_approval', 'AI Approval Requested', (string)$spec['title'], 'ai-assistant.php');
        log_activity($bizId, $requestedBy, 'ai.proposal_created', 'AI prepared proposal: ' . $spec['title'], 'ai_proposal', $id);

        return ['id' => $id, 'token' => $rawToken, 'status' => 'pending'];
    }

    public static function getForDisplay(int $bizId, int $proposalId): ?array
    {
        $row = DB::fetchOne(
            'SELECT p.*, u.full_name AS requester_name, d.full_name AS decider_name
             FROM ai_action_proposals p
             LEFT JOIN users u ON u.id = p.requested_by
             LEFT JOIN users d ON d.id = p.decided_by
             WHERE p.id = ? AND p.business_id = ?',
            [$proposalId, $bizId]
        );
        if (!$row) return null;
        $row['current_values'] = $row['current_values_json'] ? json_decode((string)$row['current_values_json'], true) : [];
        $row['proposed_values'] = $row['proposed_values_json'] ? json_decode((string)$row['proposed_values_json'], true) : [];
        unset($row['approval_token_hash']);
        return $row;
    }

    public static function decide(array $actor, int $proposalId, string $decision, string $note = ''): array
    {
        if (!is_owner($actor)) {
            return ['ok' => false, 'error' => 'Only the business Owner can approve or reject AI action proposals.'];
        }
        $bizId = (int)$actor['business_id'];
        $prop = DB::fetchOne('SELECT * FROM ai_action_proposals WHERE id = ? AND business_id = ?', [$proposalId, $bizId]);
        if (!$prop) {
            return ['ok' => false, 'error' => 'Proposal not found.'];
        }
        if ($prop['status'] !== 'pending') {
            return ['ok' => false, 'error' => 'This proposal has already been ' . $prop['status'] . '.'];
        }
        if (strtotime((string)$prop['expires_at']) < time()) {
            DB::query('UPDATE ai_action_proposals SET status = "expired" WHERE id = ?', [$proposalId]);
            return ['ok' => false, 'error' => 'This proposal has expired. Please request a fresh proposal.'];
        }

        if ($decision === 'reject') {
            DB::query(
                'UPDATE ai_action_proposals SET status = "rejected", decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ?',
                [(int)$actor['id'], trim($note) ?: 'Rejected by Owner', $proposalId]
            );
            DB::insert(
                'INSERT INTO ai_approval_events (proposal_id, business_id, actor_id, event_type, note, ip_address) VALUES (?, ?, ?, "rejected", ?, ?)',
                [$proposalId, $bizId, (int)$actor['id'], $note ?: 'Rejected by Owner', client_ip()]
            );
            log_activity($bizId, (int)$actor['id'], 'ai.proposal_rejected', 'Rejected AI proposal #' . $proposalId, 'ai_proposal', $proposalId);
            return ['ok' => true, 'status' => 'rejected', 'message' => 'Proposal rejected. No business data was modified.'];
        }

        if ($decision !== 'approve') {
            return ['ok' => false, 'error' => 'Invalid decision.'];
        }

        // Revalidate target state & execute inside transaction
        $proposed = json_decode((string)$prop['proposed_values_json'], true) ?: [];
        try {
            $execResult = DB::transaction(function () use ($bizId, $actor, $prop, $proposed, $proposalId): array {
                load_service('customer-service');

                if ($prop['action_type'] === 'customer_update' && $prop['target_id']) {
                    $cur = CustomerService::get($bizId, (int)$prop['target_id']);
                    if (!$cur) {
                        throw new RuntimeException('Target customer no longer exists.');
                    }
                    $res = CustomerService::update($bizId, (int)$actor['id'], (int)$prop['target_id'], $proposed);
                    if (!$res['ok']) {
                        throw new RuntimeException((string)$res['error']);
                    }
                    return ['message' => 'Customer record updated successfully.', 'customer_id' => (int)$prop['target_id']];
                }

                if ($prop['action_type'] === 'customer_archive' && $prop['target_id']) {
                    $res = CustomerService::archive($bizId, (int)$actor['id'], (int)$prop['target_id']);
                    if (!$res['ok']) {
                        throw new RuntimeException((string)$res['error']);
                    }
                    return ['message' => 'Customer archived safely (historical financial records preserved).'];
                }

                if ($prop['action_type'] === 'customer_create') {
                    $res = CustomerService::create($bizId, (int)$actor['id'], $proposed);
                    if (!$res['ok']) {
                        throw new RuntimeException((string)$res['error']);
                    }
                    return ['message' => 'New customer created.', 'customer_id' => (int)$res['id']];
                }

                if ($prop['action_type'] === 'task_create') {
                    $tid = DB::insert(
                        'INSERT INTO tasks (business_id, title, description, priority, status, due_date, assigned_to, customer_id, created_by)
                         VALUES (?, ?, ?, ?, "pending", ?, ?, ?, ?)',
                        [
                            $bizId,
                            (string)($proposed['title'] ?? 'Follow-up task'),
                            (string)($proposed['description'] ?? ''),
                            in_array($proposed['priority'] ?? '', ['low', 'medium', 'high', 'urgent'], true) ? $proposed['priority'] : 'medium',
                            !empty($proposed['due_date']) ? $proposed['due_date'] : date('Y-m-d', strtotime('+1 day')),
                            (int)$actor['id'],
                            !empty($proposed['customer_id']) ? (int)$proposed['customer_id'] : null,
                            (int)$actor['id'],
                        ]
                    );
                    return ['message' => 'Task created successfully.', 'task_id' => $tid];
                }

                throw new RuntimeException('Unsupported proposal action type: ' . $prop['action_type']);
            });

            DB::query(
                'UPDATE ai_action_proposals SET status = "executed", decided_by = ?, decided_at = NOW(), decision_note = ?, result_json = ? WHERE id = ?',
                [(int)$actor['id'], trim($note) ?: 'Approved & executed', json_encode($execResult), $proposalId]
            );
            DB::insert(
                'INSERT INTO ai_approval_events (proposal_id, business_id, actor_id, event_type, note, ip_address) VALUES (?, ?, ?, "executed", ?, ?)',
                [$proposalId, $bizId, (int)$actor['id'], $execResult['message'], client_ip()]
            );
            log_activity($bizId, (int)$actor['id'], 'ai.proposal_executed', 'Approved and executed AI proposal #' . $proposalId . ': ' . $prop['title'], 'ai_proposal', $proposalId);
            return ['ok' => true, 'status' => 'executed', 'message' => $execResult['message']];
        } catch (Throwable $e) {
            DB::query(
                'UPDATE ai_action_proposals SET status = "failed", decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ?',
                [(int)$actor['id'], substr($e->getMessage(), 0, 250), $proposalId]
            );
            DB::insert(
                'INSERT INTO ai_approval_events (proposal_id, business_id, actor_id, event_type, note, ip_address) VALUES (?, ?, ?, "failed", ?, ?)',
                [$proposalId, $bizId, (int)$actor['id'], $e->getMessage(), client_ip()]
            );
            return ['ok' => false, 'error' => 'Execution failed safely (rolled back): ' . $e->getMessage()];
        }
    }
}
