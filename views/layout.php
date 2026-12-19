<?php $notice = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); ?>
<!doctype html>
<html lang="es-AR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#0B3B3C">
    <title><?= e($title) ?> · Bloome</title>
    <link rel="stylesheet" href="/assets/app.css?v=2">
    <link rel="stylesheet" href="/assets/sales.css?v=2">
    <link rel="stylesheet" href="/assets/configuracion.css?v=2">
    <link rel="stylesheet" href="/assets/clientes-csv.css?v=2">
    <link rel="stylesheet" href="/assets/configuracion-formularios.css?v=2">
    <link rel="stylesheet" href="/assets/configuracion-diseno.css?v=2">
    <!-- Capa visual de Bloome: tipografía, colores y componentes. Va última para tener prioridad. -->
    <link rel="stylesheet" href="/assets/theme.css?v=5">
    <link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
</head>
<body class="<?= empty($user) ? 'guest-view' : 'app-view' ?> page-<?= e($page ?? '') ?>">
<?php if (!empty($user)): ?>
<?php
$roleNames = ['admin' => 'Administración', 'reception' => 'Recepción', 'professional' => 'Profesional'];
$initials = implode('', array_map(fn ($part) => mb_substr($part, 0, 1), array_slice(preg_split('/\s+/', trim($user['name'])) ?: [], 0, 2)));
$navItems = [
    'agenda' => ['label' => 'Agenda', 'enabled' => true,
        'icon' => '<path d="M8 2v4M16 2v4"/><rect x="3" y="4" width="18" height="18" rx="3"/><path d="M3 10h18"/>'],
    'sales' => ['label' => 'Ventas', 'enabled' => canEdit($user),
        'icon' => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>'],
    'caja' => ['label' => 'Caja', 'enabled' => canEdit($user),
        'icon' => '<rect x="2" y="6" width="20" height="14" rx="3"/><path d="M2 11h20"/><path d="M6 16h4"/>'],
    'clients' => ['label' => 'Clientes', 'enabled' => true,
        'icon' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>'],
    'estadisticas' => ['label' => 'Estadísticas', 'enabled' => canEdit($user),
        'icon' => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/>'],
    'configuracion' => ['label' => 'Configuración', 'enabled' => canManageEmployees($user),
        'icon' => '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3"/><path d="M1 14h6M9 8h6M17 16h6"/>'],
];
?>
<a class="skip-link" href="#main">Ir al contenido</a>

<div class="shell">
    <!-- Barra lateral: marca y navegación principal. En celular se abre desde el botón de menú. -->
    <aside class="shell-sidebar" id="shell-sidebar" aria-label="Menú principal">
        <a class="shell-brand" href="<?= e(url('dashboard')) ?>" title="Ir al inicio">
            <img src="/assets/brand-logo-blanco.png" alt="BLOOME Estética Integral" width="150" height="38">
        </a>

        <nav class="shell-nav" aria-label="Navegación principal">
            <a class="shell-nav-item<?= ($page ?? '') === 'dashboard' ? ' active' : '' ?>" href="<?= e(url('dashboard')) ?>" <?= ($page ?? '') === 'dashboard' ? 'aria-current="page"' : '' ?>>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
                <span>Inicio</span>
            </a>
            <?php foreach ($navItems as $key => $item):
                if (!$item['enabled']) continue;
                $isActive = ($page === $key)
                    || ($key === 'agenda' && str_starts_with((string)$page, 'appointment-'))
                    || ($key === 'clients' && in_array($page, ['client', 'clients-import'], true))
                    || ($key === 'clients' && str_starts_with((string)$page, 'client-'))
                    || ($key === 'sales' && in_array($page, ['sale', 'sale-new', 'sale-pay', 'sale-void'], true))
                    || ($key === 'caja' && in_array($page, ['caja-movement', 'caja-close', 'deposit-new'], true))
                    || ($key === 'estadisticas' && str_starts_with((string)$page, 'estadisticas-'))
                    || ($key === 'configuracion' && in_array($page, ['employees', 'employee', 'employee-new', 'employee-edit', 'schedule', 'holidays', 'holiday-new', 'auditoria', 'employee-vacation-new'], true));
            ?>
                <a class="shell-nav-item<?= $isActive ? ' active' : '' ?>" href="<?= e(url($key)) ?>" <?= $isActive ? 'aria-current="page"' : '' ?>>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><?= $item['icon'] ?></svg>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="shell-account">
            <a class="shell-user" href="<?= e(url('profile')) ?>" title="Ver mi perfil">
                <span class="shell-avatar" aria-hidden="true"><?= e(mb_strtoupper($initials)) ?></span>
                <span class="shell-user-text">
                    <strong><?= e($user['name']) ?></strong>
                    <small><?= e($roleNames[$user['role']] ?? $user['role']) ?></small>
                </span>
            </a>
            <form action="<?= e(url('logout')) ?>" method="post">
                <?= csrfField() ?>
                <button type="submit" class="shell-logout" title="Cerrar sesión">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>
                    <span>Salir</span>
                </button>
            </form>
        </div>
    </aside>
    <div class="shell-scrim" data-nav-close hidden></div>

    <div class="shell-body">
        <!-- Barra superior: búsqueda de clientes y acción rápida. -->
        <header class="shell-topbar">
            <button type="button" class="shell-menu-button" aria-controls="shell-sidebar" aria-expanded="false" data-nav-toggle>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                <span class="sr-only">Abrir menú</span>
            </button>
            <a class="shell-topbar-logo" href="<?= e(url('dashboard')) ?>"><img src="/assets/brand-logo-pino.png" alt="BLOOME" width="112" height="28"></a>
            <form class="shell-search" method="get" action="/" role="search">
                <input type="hidden" name="page" value="clients">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" name="q" placeholder="Buscar cliente por nombre, teléfono o email" aria-label="Buscar cliente">
            </form>
            <a class="shell-search-link" href="<?= e(url('clients')) ?>" title="Buscar cliente"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><span class="sr-only">Buscar cliente</span></a>
            <?php if (canEdit($user)): ?>
                <a class="shell-quick-action" title="Nuevo turno (tecla N)" href="<?= e(url('appointment-new')) ?>">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    <span>Turno</span>
                </a>
            <?php endif; ?>
        </header>

        <?php
        // Submenú de secciones con varias pantallas (Configuración y Estadísticas):
        // permite moverse entre ellas sin volver cada vez a la pantalla principal.
        $subnav = [];
        $section = (string)($_GET['seccion'] ?? '');
        $statsView = (string)($_GET['v'] ?? 'general');
        $configPages = ['employees', 'employee', 'employee-new', 'employee-edit', 'schedule', 'holidays', 'holiday-new', 'auditoria', 'employee-vacation-new'];
        if (canManageEmployees($user) && (($page === 'configuracion' && $section !== '') || in_array($page, $configPages, true))) {
            $subnavTitle = 'Configuración';
            $subnav = [
                ['Todo', url('configuracion'), false],
                ['Centro', url('configuracion', ['seccion' => 'centro']), $page === 'configuracion' && $section === 'centro'],
                ['Diseño', url('configuracion', ['seccion' => 'diseno']), $page === 'configuracion' && $section === 'diseno'],
                ['Equipo', url('employees'), in_array($page, ['employees', 'employee', 'employee-new', 'employee-edit', 'employee-vacation-new'], true)],
                ['Categorías', url('configuracion', ['seccion' => 'categorias']), $page === 'configuracion' && $section === 'categorias'],
                ['Servicios', url('configuracion', ['seccion' => 'servicios']), $page === 'configuracion' && $section === 'servicios'],
                ['Horarios', url('schedule'), $page === 'schedule'],
                ['Feriados', url('holidays'), in_array($page, ['holidays', 'holiday-new'], true)],
                ['Registro de acciones', url('auditoria'), $page === 'auditoria'],
            ];
        } elseif (canEdit($user) && str_starts_with((string)$page, 'estadisticas-')) {
            $subnavTitle = 'Estadísticas';
            $subnav = [['Todos los informes', url('estadisticas'), false]];
            foreach (['estadisticas-ventas' => ['general' => 'Ventas', 'categoria' => 'Ventas por categoría', 'servicio' => 'Por servicio', 'genero' => 'Por género'],
                      'estadisticas-gastos' => ['general' => 'Gastos', 'categoria' => 'Gastos por categoría'],
                      'estadisticas-horas' => ['general' => 'Horas trabajadas']] as $reportPage => $views) {
                foreach ($views as $view => $label) {
                    $subnav[] = [$label, url($reportPage, ['v' => $view]), $page === $reportPage && $statsView === $view];
                }
            }
        }
        ?>
        <main id="main" class="shell-main figma-main">
            <?php if ($subnav): ?>
                <nav class="section-tabs" aria-label="<?= e($subnavTitle) ?>">
                    <span class="section-tabs-title"><?= e($subnavTitle) ?></span>
                    <div class="section-tabs-list">
                        <?php foreach ($subnav as [$label, $href, $current]): ?>
                            <a class="section-tab<?= $current ? ' is-current' : '' ?>" href="<?= e($href) ?>" <?= $current ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
                        <?php endforeach; ?>
                    </div>
                </nav>
            <?php endif; ?>
            <?php if ($notice): ?>
                <div class="notice success" role="status">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    <span><?= e($notice) ?></span>
                    <button type="button" class="notice-close" data-notice-close aria-label="Cerrar aviso">×</button>
                </div>
            <?php endif; ?>
            <?= $content ?>
        </main>
    </div>
</div>
<?php else: ?>
<main id="main">
    <?php if ($notice): ?>
        <div class="notice success guest-notice" role="status"><?= e($notice) ?></div>
    <?php endif; ?>
    <?= $content ?>
</main>
<?php endif; ?>
<script src="/assets/agenda-colors.js?v=2" defer></script>
<script src="/assets/app.js?v=3" defer></script>
</body>
</html>
