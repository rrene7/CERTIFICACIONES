<?php
include __DIR__ . "/../includes/check_auth.php";
include __DIR__ . "/../header.php";
?>

<div class="container mt-4">
    <?php if (isset($titulo)): ?>
        <h2><?php echo htmlspecialchars($titulo); ?></h2>
    <?php endif; ?>
    <?php if (isset($contenido)) echo $contenido; ?>
</div>

<?php include __DIR__ . "/../footer.php"; ?>
