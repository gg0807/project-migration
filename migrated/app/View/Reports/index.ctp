<h1>Clinic Revenue Report (Tenant #<?php echo $tenantId; ?>)</h1>
<p>
    <a href="<?php echo $this->Html->url('/dashboard'); ?>">Home</a> |
    <a href="<?php echo $this->Html->url('/patients'); ?>">Patients</a> |
    <a href="<?php echo $this->Html->url('/appointments'); ?>">Appointments</a> |
    <a href="<?php echo $this->Html->url('/billing'); ?>">Billing</a> |
    <a href="<?php echo $this->Html->url('/logout'); ?>">Logout</a>
</p>

<form method="get" action="<?php echo $this->Html->url('/reports'); ?>">
    From: <input type="date" name="from" value="<?php echo htmlspecialchars((string) $from); ?>">
    To: <input type="date" name="to" value="<?php echo htmlspecialchars((string) $to); ?>">
    <button type="submit">Filter</button>
    <a href="<?php echo $this->Html->url('/reports'); ?>?from=<?php echo urlencode((string) $from); ?>&amp;to=<?php echo urlencode((string) $to); ?>&amp;export=csv">Export CSV</a>
</form>

<?php if ($error !== ''): ?>
    <p><strong><?php echo htmlspecialchars($error); ?></strong></p>
<?php endif; ?>

<p>Total Billed: <strong>$<?php echo number_format($grandTotal, 2); ?></strong> |
   Total Collected: <strong>$<?php echo number_format($collectedTotal, 2); ?></strong> |
   Outstanding: <strong>$<?php echo number_format($outstandingTotal, 2); ?></strong></p>

<table border="1" cellpadding="6">
    <tr>
        <th>Doctor</th>
        <th>Invoices</th>
        <th>Total Billed</th>
        <th>Total Collected</th>
    </tr>
    <?php foreach ($doctorList as $doc): ?>
    <tr>
        <td><?php echo htmlspecialchars((string) $doc['doctor']); ?></td>
        <td><?php echo htmlspecialchars($this->Crm->formatTags($doc['invoices'])); ?></td>
        <td>$<?php echo number_format($doc['billed'], 2); ?></td>
        <td>$<?php echo number_format($doc['collected'], 2); ?></td>
    </tr>
    <?php endforeach; ?>
</table>
