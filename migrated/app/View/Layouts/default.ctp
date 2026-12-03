<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title><?php echo h($title_for_layout); ?> - <?php echo APP_NAME; ?></title>
</head>
<body>
    <?php echo $this->fetch('content'); ?>
</body>
</html>
