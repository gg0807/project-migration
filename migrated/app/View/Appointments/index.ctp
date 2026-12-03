<h1>Appointments (Clinic Tenant #<?php echo $tenantId; ?>)</h1>
<p>
    <a href="<?php echo $this->Html->url('/dashboard'); ?>">Home</a> |
    <a href="<?php echo $this->Html->url('/patients'); ?>">Patients</a> |
    <a href="<?php echo $this->Html->url('/billing'); ?>">Billing</a> |
    <a href="<?php echo $this->Html->url('/reports'); ?>">Reports</a> |
    <a href="<?php echo $this->Html->url('/logout'); ?>">Logout</a>
</p>

<?php if ($notice != ''): ?>
    <p><strong><?php echo htmlspecialchars((string) $notice); ?></strong></p>
<?php endif; ?>

<table border="1" cellpadding="6">
    <tr>
        <th>Date</th>
        <th>MRN</th>
        <th>Patient</th>
        <th>Doctor</th>
        <th>Type</th>
        <th>Fee</th>
        <th>Status</th>
    </tr>
    <?php foreach ($appointments as $a): ?>
    <tr>
        <td><?php echo htmlspecialchars((string) $a['appointment_date']); ?></td>
        <td><?php echo htmlspecialchars((string) $a['mrn']); ?></td>
        <td><?php echo htmlspecialchars($a['first_name'] . ' ' . $a['last_name']); ?></td>
        <td><?php echo htmlspecialchars((string) $a['doctor_name']); ?></td>
        <td><?php echo htmlspecialchars((string) $a['visit_type']); ?></td>
        <td>$<?php echo number_format($a['consultation_fee'], 2); ?></td>
        <td><?php echo htmlspecialchars((string) $a['status']); ?></td>
    </tr>
    <?php endforeach; ?>
</table>
