<h1><?php echo APP_NAME; ?> (v<?php echo APP_VERSION; ?> — CakePHP 2.10)</h1>

<?php if ($error != ''): ?>
    <p style="color:red;"><?php echo htmlspecialchars((string) $error); ?></p>
<?php endif; ?>

<?php if ($currentUserId > 0): ?>
    <p>Logged in as <strong><?php echo htmlspecialchars((string) $currentFullName); ?></strong> (Tenant #<?php echo $currentTenantId; ?>)</p>
    <ul>
        <li><a href="<?php echo $this->Html->url('/patients'); ?>">Patients Directory</a></li>
        <li><a href="<?php echo $this->Html->url('/appointments'); ?>">Appointments</a></li>
        <li><a href="<?php echo $this->Html->url('/billing'); ?>">Billing &amp; Invoices</a></li>
        <li><a href="<?php echo $this->Html->url('/reports'); ?>">Clinic Reports</a></li>
        <li><a href="<?php echo $this->Html->url('/logout'); ?>">Logout</a></li>
    </ul>
<?php else: ?>
    <form method="post" action="<?php echo $this->Html->url('/login'); ?>">
        <label>Username: <input type="text" name="username" value="admin_sunrise"></label><br>
        <label>Password: <input type="password" name="password" value="password123"></label><br>
        <button type="submit">Sign In</button>
    </form>
<?php endif; ?>
