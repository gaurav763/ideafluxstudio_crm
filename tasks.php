<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_permission('tasks.view');
$bizId = (int)$user['business_id'];

if (is_post()) {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        require_permission('tasks.create');
        $title = trim((string)($_POST['title'] ?? ''));
        if ($title === '') {
            flash('error', 'Task title is required.');
        } else {
            $assignedTo = can('tasks.assign', $user) ? (safe_int($_POST['assigned_to'] ?? 0) ?: (int)$user['id']) : (int)$user['id'];
            $id = DB::insert(
                'INSERT INTO tasks (business_id, title, description, priority, status, due_date, assigned_to, customer_id, lead_id, created_by)
                 VALUES (?, ?, ?, ?, "pending", ?, ?, ?, ?, ?)',
                [
                    $bizId, $title,
                    trim((string)($_POST['description'] ?? '')) ?: null,
                    in_array($_POST['priority'] ?? '', ['low', 'medium', 'high', 'urgent'], true) ? $_POST['priority'] : 'medium',
                    trim((string)($_POST['due_date'] ?? '')) ?: null,
                    $assignedTo,
                    safe_int($_POST['customer_id'] ?? 0) ?: null,
                    safe_int($_POST['lead_id'] ?? 0) ?: null,
                    (int)$user['id'],
                ]
            );
            log_activity($bizId, (int)$user['id'], 'task.created', 'Created task: ' . $title, 'task', $id);
            flash('success', 'Task created.');
        }
        redirect('tasks.php');
    } elseif ($action === 'status') {
        require_permission('tasks.complete');
        $id = safe_int($_POST['id'] ?? 0);
        $status = (string)($_POST['status'] ?? 'pending');
        if (in_array($status, ['pending', 'in_progress', 'completed', 'cancelled'], true)) {
            $completedAt = $status === 'completed' ? date('Y-m-d H:i:s') : null;
            DB::query('UPDATE tasks SET status = ?, completed_at = ? WHERE id = ? AND business_id = ?', [$status, $completedAt, $id, $bizId]);
            flash('success', 'Task status updated.');
        }
        redirect('tasks.php');
    }
}

$statusFilter = (string)($_GET['status'] ?? '');
$where = ['t.business_id = ?'];
$params = [$bizId];
if (in_array($statusFilter, ['pending', 'in_progress', 'completed', 'cancelled'], true)) {
    $where[] = 't.status = ?';
    $params[] = $statusFilter;
} elseif ($statusFilter === 'overdue') {
    $where[] = 't.status IN ("pending","in_progress") AND t.due_date < CURDATE()';
}

$tasks = DB::fetchAll(
    'SELECT t.*, u.full_name AS assignee_name, c.full_name AS customer_name, c.company_name AS customer_company
     FROM tasks t
     LEFT JOIN users u ON u.id = t.assigned_to
     LEFT JOIN customers c ON c.id = t.customer_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY FIELD(t.status, "pending", "in_progress", "completed", "cancelled"), t.due_date ASC',
    $params
);
$managers = DB::fetchAll('SELECT id, full_name FROM users WHERE business_id = ? AND is_active = 1 ORDER BY full_name', [$bizId]);
$customers = DB::fetchAll('SELECT id, full_name, company_name FROM customers WHERE business_id = ? AND archived_at IS NULL ORDER BY full_name LIMIT 200', [$bizId]);
$openNewModal = ($_GET['action'] ?? '') === 'new' && can('tasks.create', $user);

$pageTitle = 'Tasks & Reminders';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div class="page-header-left">
    <h1>Tasks &amp; Reminders</h1>
    <p class="page-subtitle">Keep follow-ups, collections, and deliverables on schedule.</p>
  </div>
  <div class="page-actions">
    <?php if (can('tasks.create', $user)): ?>
      <button type="button" class="btn btn-primary btn-sm" data-open-modal="taskModal"><?= icon('plus', 15) ?> Add Task</button>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="filter-bar">
    <a href="tasks.php" class="btn btn-sm <?= $statusFilter === '' ? 'btn-primary' : 'btn-outline' ?>">All</a>
    <a href="?status=pending" class="btn btn-sm <?= $statusFilter === 'pending' ? 'btn-primary' : 'btn-outline' ?>">Pending</a>
    <a href="?status=in_progress" class="btn btn-sm <?= $statusFilter === 'in_progress' ? 'btn-primary' : 'btn-outline' ?>">In Progress</a>
    <a href="?status=overdue" class="btn btn-sm <?= $statusFilter === 'overdue' ? 'btn-danger' : 'btn-outline' ?>">Overdue</a>
    <a href="?status=completed" class="btn btn-sm <?= $statusFilter === 'completed' ? 'btn-success' : 'btn-outline' ?>">Completed</a>
  </div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Task</th><th>Priority</th><th>Due Date</th><th>Customer</th><th>Assigned To</th><th>Status</th><th class="text-right">Update</th></tr></thead>
      <tbody>
        <?php if (!$tasks): ?>
          <tr><td colspan="7" class="text-center text-muted" style="padding:28px;">No tasks match the selected filter.</td></tr>
        <?php else: foreach ($tasks as $t): ?>
          <?php $isOverdue = in_array($t['status'], ['pending', 'in_progress'], true) && !empty($t['due_date']) && strtotime((string)$t['due_date']) < strtotime(date('Y-m-d')); ?>
          <tr>
            <td>
              <div class="font-semibold"><?= e($t['title']) ?> <?php if (!empty($t['is_demo'])): ?><span class="badge-demo">DEMO</span><?php endif; ?></div>
              <?php if ($t['description']): ?><div class="text-xs text-muted"><?= e($t['description']) ?></div><?php endif; ?>
            </td>
            <td><span class="badge <?= match ($t['priority']) { 'urgent','high' => 'badge-danger', 'medium' => 'badge-warning', default => 'badge-neutral' } ?>"><?= e(ucfirst((string)$t['priority'])) ?></span></td>
            <td class="<?= $isOverdue ? 'text-danger font-semibold' : '' ?>">
              <?= e(format_date($t['due_date'])) ?>
              <?= $isOverdue ? '<div class="text-xs">Overdue</div>' : '' ?>
            </td>
            <td><?= $t['customer_id'] ? '<a href="customer-view.php?id=' . (int)$t['customer_id'] . '">' . e($t['customer_company'] ?: $t['customer_name']) . '</a>' : '—' ?></td>
            <td class="text-sm text-muted"><?= e($t['assignee_name'] ?: 'Unassigned') ?></td>
            <td><span class="badge <?= status_badge_class((string)$t['status']) ?>"><?= e(label_from_slug((string)$t['status'])) ?></span></td>
            <td class="actions-cell">
              <?php if (can('tasks.complete', $user)): ?>
                <form method="post" style="display:inline;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="status">
                  <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                  <select name="status" class="form-select form-control-sm" onchange="this.form.submit()" style="width:auto;">
                    <option value="pending" <?= $t['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="in_progress" <?= $t['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                    <option value="completed" <?= $t['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                    <option value="cancelled" <?= $t['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                  </select>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (can('tasks.create', $user)): ?>
<div class="modal-overlay" id="taskModal" <?= $openNewModal ? '' : 'hidden' ?>>
  <div class="modal-box">
    <div class="modal-header"><h3 class="modal-title">Add Task / Reminder</h3><button type="button" class="icon-btn" data-close-modal="taskModal"><?= icon('x', 18) ?></button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group span-full"><label class="form-label">Title *</label><input type="text" name="title" class="form-control" required></div>
          <div class="form-group"><label class="form-label">Priority</label>
            <select name="priority" class="form-select">
              <option value="low">Low</option>
              <option value="medium" selected>Medium</option>
              <option value="high">High</option>
              <option value="urgent">Urgent</option>
            </select>
          </div>
          <div class="form-group"><label class="form-label">Due Date</label><input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
          <div class="form-group"><label class="form-label">Linked Customer</label>
            <select name="customer_id" class="form-select">
              <option value="">None</option>
              <?php foreach ($customers as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['company_name'] ?: $c['full_name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="form-group"><label class="form-label">Assign To</label>
            <select name="assigned_to" class="form-select">
              <?php foreach ($managers as $m): ?><option value="<?= (int)$m['id'] ?>" <?= (int)$m['id'] === (int)$user['id'] ? 'selected' : '' ?>><?= e($m['full_name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="form-group span-full"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2"></textarea></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close-modal="taskModal">Cancel</button>
        <button type="submit" class="btn btn-primary">Create Task</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
