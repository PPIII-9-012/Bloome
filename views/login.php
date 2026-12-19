<div class="login-shell">
    <div class="login-photo">
        <img src="/assets/brand-recepcion.webp" alt="" width="1100" height="1466">
        <div class="login-photo-caption">
            <p>Cada turno, cada clienta, en su lugar.</p>
            <small>Sistema de gestión de Bloome · Estética integral</small>
        </div>
    </div>

    <div class="login-panel">
        <div class="login-card">
            <img src="/assets/brand-logo-pino.png" alt="BLOOME Estética Integral" class="login-logo" width="170" height="43">
            <h1>Hola de nuevo</h1>
            <p class="login-lead">Ingresá con tu correo del centro.</p>

            <?php if ($errors): ?>
                <div class="notice error" role="alert">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    <span><?= e($errors['login']) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('login')) ?>">
                <?= csrfField() ?>
                <div class="login-field">
                    <label for="email">Correo electrónico</label>
                    <input id="email" name="email" type="email" autocomplete="username" value="<?= e($email) ?>" required maxlength="190" placeholder="nombre@bloome.ar" autofocus>
                </div>
                <div class="login-field">
                    <label for="password">Contraseña</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required maxlength="1024">
                </div>
                <button class="login-submit" type="submit">Ingresar</button>
            </form>

            <?php if (is_file(ROOT . '/views/forgot-password.php')): ?>
                <p class="login-help"><a href="<?= e(url('forgot-password')) ?>">¿Olvidaste tu contraseña?</a></p>
            <?php else: ?>
                <p class="login-help">¿Olvidaste tu contraseña? Pedile a la administración del centro que la restablezca.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
