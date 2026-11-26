<?php
require __DIR__ . '/includes/bootstrap.php';
$u = current_user();
page_start('Home');
?>

<section class="hero">
    <p class="eyebrow">A clearer way to manage school</p>
    <h1>Everything your school needs, in one place.</h1>
    <p>EducTruck connects staff workflows, student and parent portals, attendance, and term report cards in one school workspace.</p>
    <div class="actions">
        <?php if ($u): ?>
            <a class="btn" href="dashboard.php">Go to your dashboard</a>
        <?php else: ?>
            <a class="btn" href="login.php">Sign in</a>
            <a class="btn secondary" href="register.php">Create an account</a>
        <?php endif; ?>
    </div>
</section>

<section class="page-heading">
    <div>
        <p class="eyebrow">Built for your school community</p>
        <h2>Simple tools. Better visibility.</h2>
        <p>Role-based workspaces keep everyone focused on the information they need.</p>
    </div>
</section>

<section class="grid">
    <article>
        <h2>School administrators</h2>
        <p>Create staff accounts, publish grades, and review school-wide attendance statistics.</p>
    </article>
    <article>
        <h2>Teachers</h2>
        <p>Provision student rosters, record attendance, enter assessment marks, and confirm promotion decisions.</p>
    </article>
    <article>
        <h2>Students</h2>
        <p>Claim your account with a school registration number and view published term report cards.</p>
    </article>
    <article>
        <h2>Parents and guardians</h2>
        <p>Link students using the guardian email held by the school and follow their published progress.</p>
    </article>
</section>

<?php page_end(); ?>
