<h1><?php echo APP_NAME; ?> Dashboard (Tenant #<?php echo $currentTenantId; ?>)</h1>
<p>Logged in as <strong><?php echo htmlspecialchars((string) $currentFullName); ?></strong> (Role: <?php echo htmlspecialchars((string) $currentRole); ?>)</p>
<ul>
    <li><a href="<?php echo $this->Html->url('/patients'); ?>">Patients Directory</a></li>
    <li><a href="<?php echo $this->Html->url('/appointments'); ?>">Appointments</a></li>
    <li><a href="<?php echo $this->Html->url('/billing'); ?>">Billing &amp; Invoices</a></li>
    <li><a href="<?php echo $this->Html->url('/reports'); ?>">Clinic Reports</a></li>
    <li><a href="<?php echo $this->Html->url('/logout'); ?>">Logout</a></li>
</ul>
