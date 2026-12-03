<h1>Billing &amp; Invoices (Clinic Tenant #<?php echo $tenantId; ?>)</h1>
<p>
    <a href="<?php echo $this->Html->url('/dashboard'); ?>">Home</a> |
    <a href="<?php echo $this->Html->url('/patients'); ?>">Patients</a> |
    <a href="<?php echo $this->Html->url('/appointments'); ?>">Appointments</a> |
    <a href="<?php echo $this->Html->url('/reports'); ?>">Reports</a> |
    <a href="<?php echo $this->Html->url('/logout'); ?>">Logout</a>
</p>

<?php if ($notice != ''): ?>
    <p><strong><?php echo htmlspecialchars((string) $notice); ?></strong></p>
<?php endif; ?>

<table border="1" cellpadding="6">
    <tr>
        <th>Invoice #</th>
        <th>MRN</th>
        <th>Patient</th>
        <th>Subtotal</th>
        <th>Discount %</th>
        <th>Insurance</th>
        <th>Tax</th>
        <th>Total Due</th>
        <th>Paid</th>
        <th>Status</th>
    </tr>
    <?php foreach ($invoices as $inv): ?>
    <tr>
        <td><?php echo htmlspecialchars((string) $inv['invoice_no']); ?></td>
        <td><?php echo htmlspecialchars((string) $inv['mrn']); ?></td>
        <td><?php echo htmlspecialchars($inv['first_name'] . ' ' . $inv['last_name']); ?></td>
        <td>$<?php echo number_format($inv['subtotal'], 2); ?></td>
        <td><?php echo number_format($inv['discount_percent'], 2); ?>%</td>
        <td>$<?php echo number_format($inv['insurance_coverage'], 2); ?></td>
        <td>$<?php echo number_format($inv['tax_amount'], 2); ?></td>
        <td>$<?php echo number_format($inv['total_due'], 2); ?></td>
        <td>$<?php echo number_format($inv['amount_paid'], 2); ?></td>
        <td><?php echo htmlspecialchars((string) $inv['status']); ?></td>
    </tr>
    <?php endforeach; ?>
</table>
