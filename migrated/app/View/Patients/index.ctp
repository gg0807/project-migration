<h1>Patients Directory (Clinic Tenant #<?php echo $tenantId; ?>)</h1>
<p>
    <a href="<?php echo $this->Html->url('/dashboard'); ?>">Home</a> |
    <a href="<?php echo $this->Html->url('/appointments'); ?>">Appointments</a> |
    <a href="<?php echo $this->Html->url('/billing'); ?>">Billing</a> |
    <a href="<?php echo $this->Html->url('/reports'); ?>">Reports</a> |
    <a href="<?php echo $this->Html->url('/logout'); ?>">Logout</a>
</p>

<?php if ($message != ''): ?>
    <p><strong><?php echo htmlspecialchars((string) $message); ?></strong></p>
<?php endif; ?>

<form method="get" action="<?php echo $this->Html->url('/patients'); ?>">
    <input type="text" name="q" value="<?php echo htmlspecialchars((string) $keyword); ?>" placeholder="Search name or MRN">
    <select name="status">
        <option value="">All Statuses</option>
        <option value="active" <?php if ($status == 'active') echo 'selected'; ?>>Active</option>
        <option value="pending" <?php if ($status == 'pending') echo 'selected'; ?>>Pending</option>
        <option value="inactive" <?php if ($status == 'inactive') echo 'selected'; ?>>Inactive</option>
    </select>
    <button type="submit">Search</button>
</form>

<p>Showing <?php echo count($patients); ?> patients (Active: <?php echo $activeCount; ?>, Pending: <?php echo $pendingCount; ?>)</p>

<table border="1" cellpadding="6">
    <tr>
        <th>MRN</th>
        <th>Tenant</th>
        <th>Full Name</th>
        <th>DOB</th>
        <th>Phone</th>
        <th>Insurance</th>
        <th>Status</th>
    </tr>
    <?php foreach ($patients as $p): ?>
    <tr>
        <td><?php echo htmlspecialchars((string) $p['mrn']); ?></td>
        <td><?php echo (int)$p['tenant_id']; ?></td>
        <td><?php echo htmlspecialchars((string) $p['full_name']); ?></td>
        <td><?php echo htmlspecialchars((string) $p['dob']); ?></td>
        <td><?php echo htmlspecialchars((string) $p['phone']); ?></td>
        <td><?php echo htmlspecialchars((string) $p['insurance_provider']); ?></td>
        <td><?php echo htmlspecialchars((string) $p['status']); ?></td>
    </tr>
    <?php endforeach; ?>
</table>
