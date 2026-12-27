<?php
$empresas = $empresas ?? [];
$nombre = $_SESSION['nombre'] ?? ($nombre ?? '');
$base = BASE_URL;
$idEmpresaSel = (int) ($_SESSION['id_empresa'] ?? 0);
$empresaSel = null;
foreach ($empresas as $e) {
    if ((int)($e['id_empresa'] ?? 0) === $idEmpresaSel) {
        $empresaSel = $e;
        break;
    }
}
$valorInicial = $empresaSel ? (($empresaSel['establecimiento'] ?? '001') . ' - ' . (!empty($empresaSel['nombre_comercial']) ? $empresaSel['nombre_comercial'] : $empresaSel['nombre'])) : '';

// Ruta MVC de la pantalla actual (p. ej. 'modulos/clientes' o 'config/permisos-modulos').
// Sirve para la AYUDA CONTEXTUAL: el botón del manual abre directamente el
// artículo del módulo en el que está el usuario. Se calcula aquí, una sola vez,
// para no tener que tocar las vistas de cada módulo.
$rutaActualAyuda = '';
$uriAyuda = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
$baseAyuda = rtrim((string) (parse_url((string) $base, PHP_URL_PATH) ?? ''), '/');
if ($baseAyuda !== '' && str_starts_with($uriAyuda, $baseAyuda)) {
    $uriAyuda = substr($uriAyuda, strlen($baseAyuda));
}
$partesAyuda = array_values(array_filter(explode('/', trim($uriAyuda, '/')), static fn($p) => $p !== ''));
if (($partesAyuda[0] ?? '') === 'modulos' && !empty($partesAyuda[1])) {
    $rutaActualAyuda = 'modulos/' . $partesAyuda[1];
} elseif (($partesAyuda[0] ?? '') === 'config' && !empty($partesAyuda[1])) {
    $rutaActualAyuda = 'config/' . $partesAyuda[1];
} elseif (($partesAyuda[0] ?? '') === 'home' && ($partesAyuda[1] ?? 'index') === 'index') {
    $rutaActualAyuda = \App\models\VideoAyuda::RUTA_INICIO;
}
$urlManual = $base . '/documentacion' . ($rutaActualAyuda !== '' ? '?ruta=' . urlencode($rutaActualAyuda) : '');

// VIDEO DE AYUDA del módulo abierto (se asocian en /videos-ayuda/gestion): botón «Video» junto al
// título, que cada usuario puede ocultar. No aplica en modo tarea de la Red Contable, que no tiene acceso a los videos.
$videosModulo = empty($_SESSION['red_tarea'])
    ? \App\Services\VideoAyudaService::paraModulo($rutaActualAyuda)
    : [];
$ayudaVideo = $videosModulo
    ? \App\Services\VideoAyudaService::ayudaVisible((int) ($_SESSION['id_usuario'] ?? 0), $rutaActualAyuda)
    : ['icono' => false, 'aviso' => false];
$urlVideos = $base . '/videos-ayuda' . ($videosModulo ? '?v=' . $videosModulo[0]['id'] : '');
$tituloVideos = $videosModulo ? 'Video de ayuda de esta pantalla' : 'Videos de ayuda';
?>
<?php if ($ayudaVideo['icono']): ?>
<script>
    window.CMG_VIDEOS_BASE = <?= json_encode(rtrim((string) $base, '/')) ?>;
    window.CMG_VIDEOS_AVISO = <?= $ayudaVideo['aviso'] ? 'true' : 'false' ?>;
    window.CMG_VIDEOS_RUTA = <?= json_encode($rutaActualAyuda, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    window.CMG_VIDEOS_MODULO = <?= json_encode($videosModulo, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<script defer src="<?= $base ?>/js/video-ayuda-compartir.js?v=<?= asset_ver('/js/video-ayuda-compartir.js') ?>"></script>
<script defer src="<?= $base ?>/js/videos-modulo.js?v=<?= asset_ver('/js/videos-modulo.js') ?>"></script>
<?php endif; ?>
<script>
    window.CMS_CONFIG = {
        baseUrl: '<?= $base ?>',
        idEmpresa: <?= (int)($_SESSION['id_empresa'] ?? 0) ?>,
        idUsuario: <?= (int)($_SESSION['id_usuario'] ?? 0) ?>,
        favUrl: '<?= $base ?>/preferencias/guardarEmpresaFavoritaAjax'
    };

    function setFavoriteGlobal(icon) {
        if (icon.classList.contains('cmg-loading')) return;

        // Validar que haya una empresa seleccionada
        var inputEmpresa = document.getElementById('input-empresas');
        var idEmpresaInput = document.getElementById('input-id-empresa');

        if (!inputEmpresa || !inputEmpresa.value || inputEmpresa.value.trim() === '') {
            Swal.fire({
                icon: 'warning',
                title: 'Sin empresa seleccionada',
                text: 'Por favor, selecciona una empresa antes de marcar como favorita.',
                confirmButtonText: 'Aceptar'
            });
            return;
        }

        var idEmpresa = idEmpresaInput ? idEmpresaInput.value : icon.getAttribute('data-id');
        if (!idEmpresa || idEmpresa === '0') {
            Swal.fire({
                icon: 'warning',
                title: 'Sin empresa seleccionada',
                text: 'Por favor, selecciona una empresa válida.',
                confirmButtonText: 'Aceptar'
            });
            return;
        }

        console.log("Iniciando setFavoriteGlobal para empresa:", idEmpresa);

        // Guardar estado original
        var originalClasses = icon.className;
        var originalTitle = icon.title;

        // Optimista
        icon.classList.remove('bi-star', 'text-white-50');
        icon.classList.add('bi-star-fill', 'text-warning', 'cmg-loading', 'opacity-50');
        icon.title = 'Guardando...';

        var params = new URLSearchParams();
        params.append('id_empresa', idEmpresa);

        var url = window.CMS_CONFIG.favUrl;

        fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: params
        })
        .then(function(res) {
            if (!res.ok) throw new Error("Status " + res.status);
            return res.json();
        })
        .then(function(data) {
            icon.classList.remove('cmg-loading', 'opacity-50');
            if (data.ok) {
                // Actualizar visualmente el botón para mostrar que es favorito
                icon.classList.remove('bi-star', 'text-white-50');
                icon.classList.add('bi-star-fill', 'text-warning');
                icon.title = 'Esta es tu empresa favorita';

                Swal.fire({
                    icon: 'success',
                    title: '¡Empresa guardada!',
                    text: 'La empresa ha sido marcada como favorita.',
                    timer: 2000,
                    showConfirmButton: false
                });
            } else {
                icon.className = originalClasses;
                icon.title = originalTitle;
                Swal.fire({
                    icon: 'error',
                    title: 'Error del sistema',
                    text: data.error || 'No se pudo guardar la empresa como favorita.',
                    confirmButtonText: 'Aceptar'
                });
            }
        })
        .catch(function(err) {
            icon.className = originalClasses;
            icon.title = originalTitle;
            console.error(err);
            Swal.fire({
                icon: 'error',
                title: 'Error de conexión',
                text: err.message || 'No se pudo conectar con el servidor.',
                confirmButtonText: 'Aceptar'
            });
        });
    }
</script>
<style>
    
    /* Fichas del menú móvil. TODO el panel es una sola grilla con este formato
       —avisos, accesos, ayuda y sesión—: icono arriba y rótulo corto debajo.
       Sin secciones a propósito: al ser una única grilla, las fichas ocultas no
       dejan hueco y las visibles se recolocan solas, así el bloque ocupa siempre
       el mínimo de filas. Con minmax() entran unas 6 por fila en un móvil normal
       y suben solas en pantallas anchas, sin media queries. */
    .cmg-mobile-icons-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(54px, 1fr));
        gap: 0.35rem;
        text-align: center;
    }
    .cmg-mobile-icons-grid a {
        background: #f8f9fa;
        border-radius: 0.5rem;
        padding: 0.35rem 0.2rem;
        color: var(--bs-primary) !important;
        display: flex;
        flex-direction: column;
        align-items: center;
        text-decoration: none;
        border: 1px solid #dee2e6;
        position: relative;
        overflow: hidden;
    }
    .cmg-mobile-icons-grid a i {
        font-size: 1rem !important;
        margin-bottom: 0.1rem;
    }
    /* El rótulo va en una sola línea: con la ficha estrecha, un texto largo
       ("WhatsApp", "Liquida.") partiría en dos y descuadraría el alto de la fila. */
    .cmg-mobile-icons-grid a small {
        font-size: 0.58rem;
        line-height: 1.1;
        max-width: 100%;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .cmg-mobile-icons-grid a span.badge {
        font-size: 0.5rem !important;
        padding: 0.12em 0.3em;
        top: 2px !important;
        right: 2px !important;
        transform: none !important;
        left: auto !important;
    }
    .cmg-offcanvas-menu-accordion .accordion-button {
        padding: 1rem;
        font-weight: 500;
        color: var(--bs-dark);
        background-color: transparent;
        box-shadow: none;
    }
    .cmg-offcanvas-menu-accordion .accordion-button:not(.collapsed) {
        color: var(--bs-primary);
        background-color: rgba(var(--bs-primary-rgb), 0.05);
    }
    .cmg-offcanvas-menu-accordion .accordion-body {
        padding: 0;
    }
    .cmg-offcanvas-menu-accordion .list-group-item {
        border: none;
        border-radius: 0;
        padding: 0.75rem 1rem 0.75rem 3rem;
        color: var(--bs-secondary);
        background-color: #f8f9fa;
    }
    .cmg-offcanvas-menu-accordion .list-group-item:hover {
        background-color: #e9ecef;
        color: var(--bs-primary);
    }
    /* Aviso puntual del navbar (lo usa /config al reordenar las tarjetas): mientras
       no tenga texto no debe ocupar sitio, o deja un hueco fijo delante de los
       iconos de alerta — parecía un icono que no llegó a cargar. */
    #navbar-mensajes:empty { display: none; }
    /* Acciones del navbar (escritorio) agrupadas por tipo: alertas, pendientes,
       mensajes, accesos, ayuda y sesión. La separación la pone el gap de cada
       grupo — ningún icono lleva margen propio — para que los iconos ocultos
       (d-none) no cambien el ancho de los huecos entre los que sí se ven.
       Los tres valores de abajo son los únicos que hay que tocar para apretar
       o soltar la fila. */
    .cmg-navbar-acciones {
        --cmg-nav-gap-icono: 0.65rem;  /* entre iconos de un mismo grupo */
        --cmg-nav-gap-btn:   0.35rem;  /* entre botones de un mismo grupo */
        --cmg-nav-gap-grupo: 0.5rem;   /* a cada lado de la línea divisoria */
        column-gap: var(--cmg-nav-gap-grupo);
    }
    .cmg-nav-grupo { column-gap: var(--cmg-nav-gap-icono); }
    .cmg-nav-grupo--btns { column-gap: var(--cmg-nav-gap-btn); }

    /* Línea divisoria entre grupos. Va DENTRO del grupo (::after) a propósito:
       así se va con él cuando el grupo se oculta y nunca queda una barra suelta
       al principio o al final de la fila. El último grupo (sistema y sesión)
       siempre se ve, así que es el único que no lleva línea. */
    .cmg-nav-grupo::after {
        content: "";
        width: 1px;
        height: var(--cmg-topbar-item-height, 20px); /* mismo alto que los botones */
        background: rgba(255, 255, 255, 0.3);
    }
    .cmg-nav-grupo:last-child::after { content: none; }

    /* Un grupo cuyos elementos estén TODOS ocultos, o que no se haya renderizado
       por permisos, desaparece entero: si no, seguiría aportando el gap del
       contenedor y su línea divisoria donde no hay nada. */
    .cmg-nav-grupo:not(:has(> *:not(.d-none))) { display: none; }

    /* Campana de tareas: lista de vencidas y por vencer. La misma lista se pinta en
       el desplegable (escritorio) y en su modal (móvil), por eso sus estilos no
       dependen de las variables de .dropdown-menu. */
    .cmg-tareas-grupo {
        font-size: 0.72rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.02em;
        padding: 0.5rem 0.9rem 0.3rem;
        background: #f8f9fa;
        border-bottom: 1px solid #eef0f2;
    }
    .cmg-tarea-item {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 0.75rem;
        padding: 0.45rem 0.9rem;
        font-size: 0.8rem;
        color: var(--bs-body-color);
        text-decoration: none;
        border-bottom: 1px solid #f1f3f5;
    }
    .cmg-tarea-item:hover,
    .cmg-tarea-item:focus { background: #f1f5ff; color: var(--bs-body-color); }
    .cmg-tarea-item__texto { display: flex; flex-direction: column; min-width: 0; }
    .cmg-tarea-item__titulo,
    .cmg-tarea-item__cliente { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .cmg-tarea-item__titulo { font-weight: 600; }
    .cmg-tarea-item__cliente { font-size: 0.75rem; color: var(--bs-secondary-color); }
    .cmg-tarea-item__cuando {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        flex-shrink: 0;
        font-size: 0.72rem;
        white-space: nowrap;
    }
    .cmg-tareas-resto {
        padding: 0.4rem 0.9rem;
        font-size: 0.72rem;
        color: var(--bs-secondary-color);
        border-bottom: 1px solid #f1f3f5;
    }
</style>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary cmg-navbar-compact position-relative">
    <div class="container-fluid gap-2 align-items-center py-1 d-flex flex-wrap flex-lg-nowrap">
        <!-- 1. Brand CaMaGaRe -->
        <a class="navbar-brand text-white fw-bold text-decoration-none py-0 order-0 m-0" href="<?= $base ?>/home/index">CaMaGaRe</a>

        <!-- 2. Select empresas (Desktop: order 1, Mobile: order 1 flex-grow) -->
        <div class="d-flex align-items-center order-1 me-lg-auto flex-grow-1 flex-lg-grow-0" style="min-width: 0;">
            <?php $esFavorita = (int)($_SESSION['id_empresa'] ?? 0) === (int)($idEmpresaFavorita ?? 0); ?>
            <i id="btn-favorito-global" class="bi <?= $esFavorita ? 'bi-star-fill text-warning' : 'bi-star text-white-50' ?> cursor-pointer me-2" 
               style="font-size: 1.1rem; cursor: pointer;" 
               title="<?= $esFavorita ? 'Esta es tu empresa favorita' : 'Marcar como empresa favorita' ?>"
               data-id="<?= (int)($_SESSION['id_empresa'] ?? 0) ?>"
               onclick="setFavoriteGlobal(this)"></i>

            <form id="form-cambiar-empresa" method="POST" action="<?= $base ?>/empresa/setEmpresa" class="cmg-empresas-form cmg-empresas-dropdown-wrap flex-grow-1">
                <input type="hidden" name="id_usuario" value="<?= (int) ($_SESSION['id_usuario'] ?? 0) ?>">
                <input type="hidden" name="id_empresa" id="input-id-empresa" value="<?= (int) ($_SESSION['id_empresa'] ?? 0) ?>">
                <input type="hidden" name="ruc_empresa" id="input-ruc-empresa" value="<?= htmlspecialchars($_SESSION['ruc_empresa'] ?? '') ?>">
                <input type="text" id="input-empresas" class="form-control cmg-empresas-input w-100" autocomplete="off"
                    placeholder="Seleccionar empresa..."
                    value="<?= htmlspecialchars($valorInicial) ?>"
                    data-options="<?= htmlspecialchars(json_encode(array_map(function ($e) {
                                        $nombre = !empty($e['nombre_comercial']) ? $e['nombre_comercial'] : ($e['nombre'] ?? $e['ruc'] ?? '');
                                        $texto = ($e['establecimiento'] ?? '001') . ' - ' . $nombre;
                                        return ['id' => (int)$e['id_empresa'], 'text' => $texto, 'ruc' => $e['ruc'] ?? ''];
                                    }, $empresas))) ?>">
                <div class="cmg-empresas-dropdown" id="dropdown-empresas" role="listbox">
                    <?php foreach ($empresas as $emp):
                        $nombreEmp = !empty($emp['nombre_comercial']) ? $emp['nombre_comercial'] : ($emp['nombre'] ?? $emp['ruc'] ?? '');
                        $textoEmp = ($emp['establecimiento'] ?? '001') . ' - ' . $nombreEmp;
                    ?>
                        <div class="cmg-empresas-dropdown-item" role="option" data-id="<?= (int)($emp['id_empresa'] ?? 0) ?>" data-text="<?= htmlspecialchars($textoEmp) ?>" data-ruc="<?= htmlspecialchars($emp['ruc'] ?? '') ?>" data-razon="<?= htmlspecialchars($emp['nombre'] ?? '') ?>">
                            <?= htmlspecialchars($textoEmp) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </form>
        </div>

        <!-- Fila extra en móvil -->
        <div class="w-100 d-lg-none order-2 m-0 p-0"></div>

        <!-- 3. Buscador de Módulos (Mobile: order 3, Desktop: order 2) -->
        <?php
        $flatModulos = [];
        $menuModulosParaSearch = $menuModulos ?? [];
        foreach ($menuModulosParaSearch as $mod) {
            if (!empty($mod['submodulos'])) {
                foreach ($mod['submodulos'] as $sub) {
                    $href = $sub['ruta'] ?? '#';
                    if ($href !== '#' && !preg_match('#^https?://#', $href) && !str_starts_with($href, '/')) {
                        $href = rtrim($base, '/') . '/' . ltrim($href, '/');
                    }
                    $flatModulos[] = [
                        'title' => $sub['nombre_submodulo'],
                        'path' => $mod['nombre_modulo'],
                        'icon' => iconoClase($sub['icono_submodulo'] ?? $mod['icono_modulo'] ?? ''),
                        'url' => $href
                    ];
                }
            }
        }
        ?>
        <style>
            .cmg-mobile-row-2 { width: 100%; margin-top: 0.5rem; }
            @media (min-width: 992px) { .cmg-mobile-row-2 { width: auto; margin-top: 0; } }
        </style>
        <div class="d-flex align-items-center order-3 order-lg-2 cmg-mobile-row-2">
            <div class="cmg-nav-search-wrap d-flex align-items-center flex-grow-1 flex-lg-grow-0 position-relative" id="cmg-nav-search-wrap">
                <input type="text" id="cmg-nav-search" class="form-control cmg-nav-search-input shadow-none w-100" placeholder='Presione "/" para buscar un módulo' title="Buscar un módulo del menú (atajo: tecla /)" aria-label="Buscar un módulo" autocomplete="off">
                <i class="bi bi-search cmg-nav-search-icon d-none d-lg-block position-absolute" style="right: 10px;"></i>
                <div id="cmg-nav-search-results" class="cmg-nav-search-results" style="top: 100%; right: 0; left: 0;"></div>
            </div>

            <!-- 4. Toggler para móvil (Mobile: order 4, Desktop: hidden) -->
            <button class="navbar-toggler cmg-navbar-toggler border-0 py-1 px-2 ms-2 d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#offcanvasMobileMenu" aria-controls="offcanvasMobileMenu" aria-expanded="false" aria-label="Abrir menú">
                <i class="bi bi-list text-white" style="font-size: 1.6rem;"></i>
            </button>
        </div>

        <!-- 5. Acciones de escritorio (en móvil van en el offcanvas). Agrupadas por
             tipo, de izquierda a derecha: alertas > pendientes > mensajes > accesos >
             ayuda > sistema y sesión. Cada grupo es un flex con su propio gap y los
             iconos NO llevan margen propio (ver .cmg-nav-grupo en el <style> de arriba):
             así los iconos ocultos no alteran la separación de los que sí se ven, y un
             grupo entero sin nada visible desaparece sin dejar hueco. -->
        <div class="d-none d-lg-flex flex-row align-items-center order-lg-5 ms-lg-3 cmg-navbar-acciones">
            <span class="navbar-text text-white-50 small" id="navbar-mensajes"></span>

            <!-- Grupo 1 · ALERTAS: rechazos del SRI y cosas que se vencen. -->
            <div class="d-flex align-items-center cmg-nav-grupo">

                <!-- Novedad SRI: documentos devueltos / no autorizados / con error (badge de alerta + desglose) -->
                <div class="dropdown d-none cmg-novedad-sri-wrap">
                    <a class="text-white text-decoration-none position-relative" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false" title="Documentos con novedad del SRI">
                        <i class="bi bi-exclamation-octagon-fill text-warning" style="font-size: 1.1rem;"></i>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger cmg-novedad-sri-total" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="min-width: 270px; z-index: 5065;">
                        <li><h6 class="dropdown-header text-danger"><i class="bi bi-exclamation-triangle me-1"></i>Documentos con novedad del SRI</h6></li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <a data-aviso="novedad_sri" class="dropdown-item d-none d-flex justify-content-between align-items-center cmg-nov-item" data-nov="facturas" href="<?= $base ?>/modulos/factura-venta">
                            <span><i class="bi bi-receipt me-2 text-muted"></i>Facturas de venta</span>
                            <span class="badge bg-danger rounded-pill cmg-nov-badge-facturas">0</span>
                        </a>
                        <a data-aviso="novedad_sri" class="dropdown-item d-none d-flex justify-content-between align-items-center cmg-nov-item" data-nov="liquidaciones" href="<?= $base ?>/modulos/liquidacion-compra">
                            <span><i class="bi bi-file-earmark-text me-2 text-muted"></i>Liquidaciones de compra</span>
                            <span class="badge bg-danger rounded-pill cmg-nov-badge-liquidaciones">0</span>
                        </a>
                        <a data-aviso="novedad_sri" class="dropdown-item d-none d-flex justify-content-between align-items-center cmg-nov-item" data-nov="retenciones_compras" href="<?= $base ?>/modulos/retenciones_compras">
                            <span><i class="bi bi-percent me-2 text-muted"></i>Retenciones de compra</span>
                            <span class="badge bg-danger rounded-pill cmg-nov-badge-retenciones_compras">0</span>
                        </a>
                        <a data-aviso="novedad_sri" class="dropdown-item d-none d-flex justify-content-between align-items-center cmg-nov-item" data-nov="notas_credito" href="<?= $base ?>/modulos/notas_credito">
                            <span><i class="bi bi-file-earmark-minus me-2 text-muted"></i>Notas de crédito</span>
                            <span class="badge bg-danger rounded-pill cmg-nov-badge-notas_credito">0</span>
                        </a>
                        <a data-aviso="novedad_sri" class="dropdown-item d-none d-flex justify-content-between align-items-center cmg-nov-item" data-nov="guias_remision" href="<?= $base ?>/modulos/guias_remision">
                            <span><i class="bi bi-truck me-2 text-muted"></i>Guías de remisión</span>
                            <span class="badge bg-danger rounded-pill cmg-nov-badge-guias_remision">0</span>
                        </a>
                    </ul>
                </div>

                <!-- Empresas del sistema sin controladora / sin suscripción (solo nivel 3, en la empresa
                     que vende el sistema). Cada línea abre Empresas del sistema ya filtrado. -->
                <div class="dropdown d-none cmg-empsusc-wrap">
                    <a class="text-white text-decoration-none position-relative" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false" title="Empresas sin controladora o sin suscripción">
                        <i class="bi bi-building-exclamation text-warning" style="font-size: 1.1rem;"></i>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger cmg-empsusc-total" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="min-width: 280px; z-index: 5065;">
                        <li><h6 class="dropdown-header text-danger"><i class="bi bi-building-exclamation me-1"></i>Empresas del sistema por revisar</h6></li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <a data-aviso="sin_controladora" class="dropdown-item d-none d-flex justify-content-between align-items-center cmg-empsusc-item" data-empsusc="sin_controladora" href="<?= $base ?>/config/empresas-sistema">
                            <span><i class="bi bi-diagram-2 me-2 text-muted"></i>Sin empresa controladora</span>
                            <span class="badge bg-danger rounded-pill cmg-empsusc-badge-sin_controladora">0</span>
                        </a>
                        <a data-aviso="sin_suscripcion" class="dropdown-item d-none d-flex justify-content-between align-items-center cmg-empsusc-item" data-empsusc="sin_suscripcion" href="<?= $base ?>/config/empresas-sistema">
                            <span><i class="bi bi-shield-exclamation me-2 text-muted"></i>Sin suscripción</span>
                            <span class="badge bg-danger rounded-pill cmg-empsusc-badge-sin_suscripcion">0</span>
                        </a>
                        <a data-aviso="susc_por_asignar" class="dropdown-item d-none d-flex justify-content-between align-items-center cmg-empsusc-item" data-empsusc="susc_por_asignar" href="<?= $base ?>/config/empresas-sistema" title="Se facturan a otra empresa que tiene varias suscripciones: falta elegir cuál es la suya">
                            <span><i class="bi bi-link-45deg me-2 text-muted"></i>Suscripción por asignar</span>
                            <span class="badge bg-danger rounded-pill cmg-empsusc-badge-susc_por_asignar">0</span>
                        </a>
                    </ul>
                </div>

                <!-- Cheques posfechados por cobrar (recibidos / emitidos): fecha cumplida sin Fecha
                     Banco o por vencer. Cada línea abre el modal "Cheques Posfechados" de Control
                     Bancario en su pestaña. Lo llena CMG_refreshContadores (clave cheques_posfechados). -->
                <div class="dropdown d-none cmg-cheques-wrap">
                    <a class="text-white text-decoration-none position-relative" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false" title="Cheques posfechados por cobrar">
                        <i class="bi bi-cash-coin" style="font-size: 1.1rem;"></i>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark cmg-cheques-total" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="min-width: 320px; z-index: 5065;">
                        <li><h6 class="dropdown-header text-primary"><i class="bi bi-cash-coin me-1"></i>Cheques posfechados por cobrar</h6></li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <a class="dropdown-item d-none d-flex justify-content-between align-items-center gap-2 cmg-chq-item" data-chq="recibidos-listos" href="<?= $base ?>/modulos/control-bancario/posfechados-recibidos">
                            <span><i class="bi bi-box-arrow-in-down me-2 text-danger"></i>Recibidos: listos para depositar<br><small class="text-muted ms-4 cmg-chq-monto"></small></span>
                            <span class="badge bg-danger rounded-pill cmg-chq-badge">0</span>
                        </a>
                        <a class="dropdown-item d-none d-flex justify-content-between align-items-center gap-2 cmg-chq-item" data-chq="recibidos-por_vencer" href="<?= $base ?>/modulos/control-bancario/posfechados-recibidos">
                            <span><i class="bi bi-box-arrow-in-down me-2 text-warning"></i>Recibidos: por vencer<br><small class="text-muted ms-4 cmg-chq-monto"></small></span>
                            <span class="badge bg-warning text-dark rounded-pill cmg-chq-badge">0</span>
                        </a>
                        <a class="dropdown-item d-none d-flex justify-content-between align-items-center gap-2 cmg-chq-item" data-chq="emitidos-listos" href="<?= $base ?>/modulos/control-bancario/posfechados-emitidos">
                            <span><i class="bi bi-box-arrow-up me-2 text-danger"></i>Emitidos: ya se pueden cobrar<br><small class="text-muted ms-4 cmg-chq-monto"></small></span>
                            <span class="badge bg-danger rounded-pill cmg-chq-badge">0</span>
                        </a>
                        <a class="dropdown-item d-none d-flex justify-content-between align-items-center gap-2 cmg-chq-item" data-chq="emitidos-por_vencer" href="<?= $base ?>/modulos/control-bancario/posfechados-emitidos">
                            <span><i class="bi bi-box-arrow-up me-2 text-warning"></i>Emitidos: por vencer<br><small class="text-muted ms-4 cmg-chq-monto"></small></span>
                            <span class="badge bg-warning text-dark rounded-pill cmg-chq-badge">0</span>
                        </a>
                    </ul>
                </div>

                <!-- Firma electrónica por caducar / caducada (empresa activa) -->
                <a href="<?= $base ?>/modulos/empresa" class="text-white text-decoration-none position-relative d-none cmg-firma-wrap" title="Firma electrónica">
                    <i class="bi bi-file-earmark-lock-fill" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark cmg-firma-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>

                <!-- Asistente por WhatsApp: créditos del mes al 80 % / agotados (niveles 2 y 3) -->
                <a href="<?= $base ?>/modulos/asistente-whatsapp-config?tab=consumo" class="text-white text-decoration-none position-relative d-none cmg-asis-wrap" title="Créditos del asistente por WhatsApp">
                    <i class="bi bi-robot" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark cmg-asis-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>
                <!-- Asistente por WhatsApp: gasto del modo compartido cerca del tope (solo nivel 3) -->
                <a href="<?= $base ?>/config/asistente-whatsapp" class="text-white text-decoration-none position-relative d-none cmg-asistope-wrap" title="Tope del asistente compartido">
                    <i class="bi bi-cash-coin" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark cmg-asistope-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>

                <!-- Suscripción del sistema por vencer / vencida (empresa activa) -->
                <a href="<?= $base ?>/modulos/empresa" class="text-white text-decoration-none position-relative d-none cmg-suscripcion-wrap" data-aviso-suscripcion title="Suscripción del sistema">
                    <i class="bi bi-shield-exclamation" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark cmg-suscripcion-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>

                <!-- Suscripciones de clientes por vencer / vencidas (empresa administradora) -->
                <!-- En la empresa que revisa pagos reportados es un menú (Suscripciones / Pagos
                     reportados); en las demás, un enlace directo (sin data-bs-toggle: lo pone el JS). -->
                <div class="dropdown d-none cmg-suscgest-wrap" title="Suscripciones">
                    <a href="<?= $base ?>/modulos/suscripciones" class="text-white text-decoration-none position-relative cmg-suscgest-toggle" role="button" aria-expanded="false" data-navbar-link="true">
                        <i class="bi bi-arrow-repeat" style="font-size: 1.1rem;"></i>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark cmg-suscgest-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                    </a>
                    <div class="dropdown-menu dropdown-menu-end shadow-sm py-1" style="min-width: 270px; z-index: 5065;">
                        <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="<?= $base ?>/modulos/suscripciones">
                            <i class="bi bi-arrow-repeat text-primary"></i>
                            <span class="flex-grow-1">Suscripciones de clientes<span class="d-block small text-muted cmg-suscgest-detalle"></span></span>
                        </a>
                        <button type="button" class="dropdown-item d-flex align-items-center gap-2 py-2" data-susc-pagos-reportados>
                            <i class="bi bi-inbox text-primary"></i>
                            <span class="flex-grow-1">Pagos reportados<span class="d-block small text-muted">Comprobantes que enviaron los clientes</span></span>
                            <span class="badge rounded-pill bg-danger d-none cmg-suscrep-badge">0</span>
                        </button>
                    </div>
                </div>

                <!-- Tareas y obligaciones vencidas / por vencer: la campana despliega la lista
                     (se pide al abrirla, ver CMG_cargarTareasAlertas) y cada tarea abre su ficha. -->
                <div class="dropdown d-none tareas-alertas-link cmg-tareas-alertas-wrap">
                    <a class="text-white text-decoration-none position-relative tareas-alertas-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false" title="Tareas vencidas y por vencer" data-navbar-link="true">
                        <i class="bi bi-bell-fill" style="font-size: 1.1rem;"></i>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger tareas-alertas-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                    </a>
                    <div class="dropdown-menu dropdown-menu-end shadow-sm p-0 overflow-hidden" style="width: 360px; max-width: 92vw; z-index: 5065;">
                        <h6 class="dropdown-header text-danger border-bottom py-2"><i class="bi bi-bell me-1"></i>Tareas vencidas y por vencer</h6>
                        <div class="cmg-tareas-lista" style="max-height: 60vh; overflow-y: auto;"></div>
                        <a class="dropdown-item text-center small text-primary py-2" href="<?= $base ?>/config/tareas-obligaciones">Ver todas las tareas</a>
                    </div>
                </div>

                <!-- Mis Finanzas: recordatorios, cuotas y pagos personales que tocan hoy o ya vencieron.
                     La lista se pide al abrirla (CMG_cargarAvisosFinanzas) y es solo del propio usuario. -->
                <div class="dropdown d-none mis-finanzas-icon cmg-finanzas-wrap">
                    <a class="text-white text-decoration-none position-relative" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false" title="Mis Finanzas: lo que debe atender hoy" data-navbar-link="true">
                        <i class="bi bi-wallet2" style="font-size: 1.1rem;"></i>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger mis-finanzas-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                    </a>
                    <div class="dropdown-menu dropdown-menu-end shadow-sm p-0 overflow-hidden" style="width: 360px; max-width: 92vw; z-index: 5065;">
                        <h6 class="dropdown-header text-danger border-bottom py-2"><i class="bi bi-wallet2 me-1"></i>Mis Finanzas: para atender hoy</h6>
                        <div class="cmg-finanzas-lista" style="max-height: 60vh; overflow-y: auto;"></div>
                        <a class="dropdown-item text-center small text-primary py-2" href="<?= $base ?>/modulos/mis-finanzas" onclick="sessionStorage.setItem('mf_tab','situacion')">Abrir Mis Finanzas</a>
                    </div>
                </div>
            </div>

            <!-- Grupo 2 · PENDIENTES: documentos a medias que esperan al usuario. -->
            <div class="d-flex align-items-center cmg-nav-grupo">
                <a href="<?= $base ?>/modulos/pedidos" class="text-white text-decoration-none position-relative d-none cmg-icon-update pedidos-pendientes-icon" title="Pedidos pendientes">
                    <i class="bi bi-cart3" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark pedidos-pendientes-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>
                <a href="<?= $base ?>/modulos/factura-express-solicitudes" class="text-white text-decoration-none position-relative d-none cmg-icon-update factura-express-pendientes-icon" title="Solicitudes Factura Express">
                    <i class="bi bi-qr-code" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark factura-express-pendientes-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>
                <a href="<?= $base ?>/modulos/firmas_electronicas" class="text-white text-decoration-none position-relative d-none cmg-icon-update firmas-por-atender-icon" title="Firmas electrónicas por atender (pagos por revisar, por registrar en Uanataca o canceladas por Uanataca)">
                    <i class="bi bi-pen" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark firmas-por-atender-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>
                <a data-aviso="borrador" href="<?= $base ?>/modulos/factura-venta" class="text-white text-decoration-none position-relative d-none cmg-icon-update facturas-borrador-icon" title="Facturas en borrador">
                    <i class="bi bi-receipt" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark facturas-borrador-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>
                <a data-aviso="borrador" href="<?= $base ?>/modulos/notas_credito" class="text-white text-decoration-none position-relative d-none cmg-icon-update notas-credito-borrador-icon" title="Notas crédito borrador">
                    <i class="bi bi-file-earmark-minus" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark notas-credito-borrador-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>
                <a data-aviso="borrador" href="<?= $base ?>/modulos/guias_remision" class="text-white text-decoration-none position-relative d-none cmg-icon-update guias-remision-borrador-icon" title="Guías en borrador">
                    <i class="bi bi-truck" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark guias-remision-borrador-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>
                <a href="<?= $base ?>/modulos/ordenes-compra" class="text-white text-decoration-none position-relative d-none cmg-icon-update ordenes-compra-borrador-icon" title="Órdenes borrador">
                    <i class="bi bi-cart-plus" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark ordenes-compra-borrador-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>
                <a data-aviso="borrador" href="<?= $base ?>/modulos/liquidacion-compra" class="text-white text-decoration-none position-relative d-none cmg-icon-update liquidaciones-borrador-icon" title="Liquidaciones en borrador">
                    <i class="bi bi-file-earmark-text" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark liquidaciones-borrador-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>
                <a data-aviso="borrador" href="<?= $base ?>/modulos/retenciones_compras" class="text-white text-decoration-none position-relative d-none cmg-icon-update retenciones-compras-borrador-icon" title="Retenciones en borrador">
                    <i class="bi bi-percent" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark retenciones-compras-borrador-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>
                <a data-aviso="borrador" href="<?= $base ?>/modulos/car-wash" class="text-white text-decoration-none position-relative d-none cmg-icon-update carwash-borrador-icon" title="Órdenes Car-Wash en borrador (sin facturar)">
                    <i class="bi bi-car-front" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark carwash-borrador-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>
            </div>

            <!-- Grupo 3 · MENSAJES Y NOVEDADES: lo que alguien (o el sistema) tiene que decirle al usuario. -->
            <div class="d-flex align-items-center cmg-nav-grupo">
                <a href="<?= $base ?>/modulos/whatsapp-chat" class="text-white text-decoration-none position-relative d-none cmg-icon-update whatsapp-unread-icon" title="WhatsApp sin leer">
                    <i class="bi bi-whatsapp" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger text-white whatsapp-unread-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>
                <a href="<?= $base ?>/modulos/soporte-chat" class="text-white text-decoration-none position-relative d-none cmg-icon-update soporte-bandeja-icon" title="Consultas de soporte por atender">
                    <i class="bi bi-headset" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger text-white soporte-bandeja-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>
                <a href="<?= $base ?>/modulos/bandeja_social" class="text-white text-decoration-none position-relative d-none cmg-icon-update crm-bandeja-icon" title="Instagram: conversaciones sin leer (suyas o sin asignar)">
                    <i class="bi bi-instagram" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger text-white crm-bandeja-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>
                <a href="<?= $base ?>/modulos/crm" class="text-white text-decoration-none position-relative d-none cmg-icon-update crm-actividades-icon" title="CRM: actividades vencidas a su cargo">
                    <i class="bi bi-kanban" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger text-white crm-actividades-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>

                <!-- Novedades del sistema (solo escritorio): desplegable con las novedades vigentes;
                     badge = sin leer. Lo llena el JS de partials/novedades_modal.php (oculto hasta
                     saber si hay novedades). Al elegir una se abre la tarjeta flotante en esa novedad. -->
                <div class="dropdown d-none cmg-novedades-wrap">
                    <a class="text-white text-decoration-none position-relative" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false" title="Novedades del sistema">
                        <i class="bi bi-megaphone-fill" style="font-size: 1.1rem;"></i>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark cmg-novedades-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm cmg-novedades-menu" id="cmgNovedadesMenu" style="min-width: 320px; max-width: 380px; z-index: 5065;">
                        <li><h6 class="dropdown-header"><i class="bi bi-megaphone me-1"></i>Novedades vigentes</h6></li>
                    </ul>
                </div>

                <a href="#" data-bs-toggle="modal" data-bs-target="#modalSubmodulosNuevos" class="text-white text-decoration-none position-relative d-none cmg-submod-nuevos-icon" title="Módulos nuevos asignados">
                    <i class="bi bi-stars" style="font-size: 1.1rem;"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-success cmg-submod-nuevos-badge" style="font-size: 0.6rem; padding: 0.25em 0.5em;">0</span>
                </a>
            </div>

            <!-- Grupo 4 · ACCESOS: pantallas de trabajo que se abren en pestaña aparte. -->
            <div class="d-flex align-items-center cmg-nav-grupo cmg-nav-grupo--btns">
                <?php if (\App\Helpers\Permisos::puedeVer('modulos/ia-soporte')): ?>
                <a href="<?= $base ?>/modulos/ia-soporte" class="btn btn-outline-light btn-sm cmg-navbar-btn" title="IA Soporte"
                   target="_blank" rel="noopener">
                    <i class="bi bi-robot"></i>
                </a>
                <?php endif; ?>
                <?php if (\App\Helpers\Permisos::puedeVer('modulos/caja-pos')): ?>
                <a href="<?= $base ?>/modulos/caja-pos" class="btn btn-outline-light btn-sm cmg-navbar-btn" title="Punto de Venta"
                   target="_blank" rel="noopener">
                    <i class="bi bi-cash-coin"></i>
                </a>
                <?php endif; ?>
                <?php if (\App\Helpers\Permisos::puedeVer('modulos/mesas')): ?>
                <a href="<?= $base ?>/modulos/mesas/tablero" class="btn btn-outline-light btn-sm cmg-navbar-btn" title="Restaurante"
                   target="_blank" rel="noopener">
                    <i class="fa-solid fa-utensils"></i>
                </a>
                <?php endif; ?>
            </div>

            <!-- Grupo 5 · AYUDA -->
            <div class="d-flex align-items-center cmg-nav-grupo cmg-nav-grupo--btns">
                <a href="<?= htmlspecialchars($urlManual) ?>" class="btn btn-outline-light btn-sm cmg-navbar-btn"
                   title="Manual del sistema<?= $rutaActualAyuda !== '' ? ' (ayuda de esta pantalla)' : '' ?>"
                   target="_blank" rel="noopener">
                    <i class="bi bi-journal-bookmark-fill"></i>
                </a>
                <a href="<?= $urlVideos ?>" class="btn btn-outline-light btn-sm cmg-navbar-btn" title="<?= $tituloVideos ?>"
                   target="_blank" rel="noopener">
                    <i class="bi bi-play-btn-fill"></i>
                </a>
            </div>

            <!-- Grupo 6 · SISTEMA Y SESIÓN: ajustes, quién soy y salir. -->
            <div class="d-flex align-items-center cmg-nav-grupo cmg-nav-grupo--btns">
                <a href="<?= $base ?>/config" class="btn btn-outline-light btn-sm cmg-navbar-btn" title="Ajustes">
                    <i class="bi bi-gear-fill"></i>
                </a>
                <a href="<?= $base ?>/perfil" class="text-white text-decoration-none" style="font-size:0.8rem" title="Mi perfil"><i class="bi bi-person-fill me-1"></i><?= htmlspecialchars($nombre) ?></a>
                <a href="<?= rtrim($base ?? BASE_URL ?? '', '/') ?>/auth/logout" class="btn btn-outline-light btn-sm cmg-navbar-btn" title="Cerrar sesión">
                    <i class="bi bi-box-arrow-right"></i>
                </a>
            </div>
        </div>
    </div>
</nav>

<!-- Offcanvas Móvil (Menu Lateral) -->
<div class="offcanvas offcanvas-start d-lg-none" tabindex="-1" id="offcanvasMobileMenu" aria-labelledby="offcanvasMobileMenuLabel">
    <div class="offcanvas-header bg-primary text-white align-items-center py-3">
        <h5 class="offcanvas-title fw-bold m-0" id="offcanvasMobileMenuLabel">
            <i class="bi bi-person-circle me-2"></i><?= htmlspecialchars($nombre) ?>
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
    </div>
    <div class="offcanvas-body bg-light p-0" style="min-height: 0; -webkit-overflow-scrolling: touch;">
    
        <!-- Opciones de Empresa y Acceso Rapido -->
        <div class="p-3 bg-white border-bottom">
            <label class="form-label small fw-bold text-muted mb-1">Empresa actual:</label>
            <div class="d-flex align-items-center mb-3">
                <i class="bi <?= $esFavorita ? 'bi-star-fill text-warning' : 'bi-star text-secondary' ?> me-2" style="font-size: 1.2rem;"></i>
                <div class="flex-grow-1 text-truncate fw-bold text-primary" style="font-size: 0.9rem;">
                    <?= htmlspecialchars($valorInicial) ?>
                </div>
            </div>

            <!-- Todos los accesos del panel en una sola grilla, sin secciones: las
                 fichas ocultas no dejan hueco y las visibles se recolocan solas, así
                 el bloque ocupa siempre el mínimo de filas. El orden es el mismo de la
                 barra de escritorio (alertas, pendientes, mensajes, accesos, ayuda y
                 sistema), pero sin separadores ni rótulos. -->
            <div class="cmg-mobile-icons-grid">
                <a data-aviso="novedad_sri" class="cmg-icon-update cmg-nov-item d-none" data-nov="facturas" href="<?= $base ?>/modulos/factura-venta">
                    <i class="bi bi-receipt text-danger"></i>
                    <span class="position-absolute badge rounded-pill bg-danger cmg-nov-badge-facturas">0</span>
                    <small>Fact. SRI</small>
                </a>
                <a data-aviso="novedad_sri" class="cmg-icon-update cmg-nov-item d-none" data-nov="liquidaciones" href="<?= $base ?>/modulos/liquidacion-compra">
                    <i class="bi bi-file-earmark-text text-danger"></i>
                    <span class="position-absolute badge rounded-pill bg-danger cmg-nov-badge-liquidaciones">0</span>
                    <small>Liq. SRI</small>
                </a>
                <a data-aviso="novedad_sri" class="cmg-icon-update cmg-nov-item d-none" data-nov="retenciones_compras" href="<?= $base ?>/modulos/retenciones_compras">
                    <i class="bi bi-percent text-danger"></i>
                    <span class="position-absolute badge rounded-pill bg-danger cmg-nov-badge-retenciones_compras">0</span>
                    <small>Ret. SRI</small>
                </a>
                <a data-aviso="novedad_sri" class="cmg-icon-update cmg-nov-item d-none" data-nov="notas_credito" href="<?= $base ?>/modulos/notas_credito">
                    <i class="bi bi-file-earmark-minus text-danger"></i>
                    <span class="position-absolute badge rounded-pill bg-danger cmg-nov-badge-notas_credito">0</span>
                    <small>N/C SRI</small>
                </a>
                <a data-aviso="novedad_sri" class="cmg-icon-update cmg-nov-item d-none" data-nov="guias_remision" href="<?= $base ?>/modulos/guias_remision">
                    <i class="bi bi-truck text-danger"></i>
                    <span class="position-absolute badge rounded-pill bg-danger cmg-nov-badge-guias_remision">0</span>
                    <small>Guía SRI</small>
                </a>
                <a data-aviso="sin_controladora" class="cmg-icon-update cmg-empsusc-item d-none" data-empsusc="sin_controladora" href="<?= $base ?>/config/empresas-sistema">
                    <i class="bi bi-diagram-2 text-danger"></i>
                    <span class="position-absolute badge rounded-pill bg-danger cmg-empsusc-badge-sin_controladora">0</span>
                    <small>Sin ctrl.</small>
                </a>
                <a data-aviso="sin_suscripcion" class="cmg-icon-update cmg-empsusc-item d-none" data-empsusc="sin_suscripcion" href="<?= $base ?>/config/empresas-sistema">
                    <i class="bi bi-shield-exclamation text-danger"></i>
                    <span class="position-absolute badge rounded-pill bg-danger cmg-empsusc-badge-sin_suscripcion">0</span>
                    <small>Sin susc.</small>
                </a>
                <a data-aviso="susc_por_asignar" class="cmg-icon-update cmg-empsusc-item d-none" data-empsusc="susc_por_asignar" href="<?= $base ?>/config/empresas-sistema">
                    <i class="bi bi-link-45deg text-danger"></i>
                    <span class="position-absolute badge rounded-pill bg-danger cmg-empsusc-badge-susc_por_asignar">0</span>
                    <small>Susc. x asig.</small>
                </a>
                <a class="cmg-chq-tile d-none" data-chq-tile="recibidos" href="<?= $base ?>/modulos/control-bancario/posfechados-recibidos">
                    <i class="bi bi-box-arrow-in-down text-danger"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark cmg-chq-tile-badge">0</span>
                    <small>Ch. recib.</small>
                </a>
                <a class="cmg-chq-tile d-none" data-chq-tile="emitidos" href="<?= $base ?>/modulos/control-bancario/posfechados-emitidos">
                    <i class="bi bi-box-arrow-up text-danger"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark cmg-chq-tile-badge">0</span>
                    <small>Ch. emit.</small>
                </a>
                <a class="cmg-firma-wrap d-none" href="<?= $base ?>/modulos/empresa">
                    <i class="bi bi-file-earmark-lock-fill text-danger"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark cmg-firma-badge">0</span>
                    <small>Firma</small>
                </a>
                <a class="cmg-asis-wrap d-none" href="<?= $base ?>/modulos/asistente-whatsapp-config?tab=consumo">
                    <i class="bi bi-robot text-success"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark cmg-asis-badge">0</span>
                    <small>Asistente</small>
                </a>
                <a class="cmg-asistope-wrap d-none" href="<?= $base ?>/config/asistente-whatsapp">
                    <i class="bi bi-cash-coin text-danger"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark cmg-asistope-badge">0</span>
                    <small>Tope IA</small>
                </a>
                <a class="cmg-suscripcion-wrap d-none" href="<?= $base ?>/modulos/empresa" data-aviso-suscripcion>
                    <i class="bi bi-shield-exclamation text-danger"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark cmg-suscripcion-badge">0</span>
                    <small>Mi susc.</small>
                </a>
                <a class="cmg-suscgest-wrap d-none" href="<?= $base ?>/modulos/suscripciones">
                    <i class="bi bi-arrow-repeat text-danger"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark cmg-suscgest-badge">0</span>
                    <small>Suscrip.</small>
                </a>
                <a class="cmg-suscrep-tile d-none" href="#" data-susc-pagos-reportados>
                    <i class="bi bi-inbox text-danger"></i>
                    <span class="position-absolute badge rounded-pill bg-danger d-none cmg-suscrep-badge">0</span>
                    <small>Pag. report.</small>
                </a>
                <a class="cmg-icon-update tareas-alertas-link tareas-alertas-toggle d-none" href="#" data-bs-toggle="modal" data-bs-target="#modalTareasAlertas">
                    <i class="bi bi-bell-fill"></i>
                    <span class="position-absolute badge rounded-pill bg-danger tareas-alertas-badge">0</span>
                    <small>Tareas</small>
                </a>
                <a class="cmg-icon-update mis-finanzas-icon d-none" href="<?= $base ?>/modulos/mis-finanzas" onclick="sessionStorage.setItem('mf_tab','situacion')">
                    <i class="bi bi-wallet2"></i>
                    <span class="position-absolute badge rounded-pill bg-danger mis-finanzas-badge">0</span>
                    <small>Finanzas</small>
                </a>
                <a class="cmg-icon-update pedidos-pendientes-icon d-none" href="<?= $base ?>/modulos/pedidos">
                    <i class="bi bi-cart3"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark pedidos-pendientes-badge">0</span>
                    <small>Pedidos</small>
                </a>
                <a class="cmg-icon-update factura-express-pendientes-icon d-none" href="<?= $base ?>/modulos/factura-express-solicitudes">
                    <i class="bi bi-qr-code"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark factura-express-pendientes-badge">0</span>
                    <small>Express</small>
                </a>
                <a class="cmg-icon-update firmas-por-atender-icon d-none" href="<?= $base ?>/modulos/firmas_electronicas">
                    <i class="bi bi-pen"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark firmas-por-atender-badge">0</span>
                    <small>Firmas</small>
                </a>
                <a data-aviso="borrador" class="cmg-icon-update facturas-borrador-icon d-none" href="<?= $base ?>/modulos/factura-venta">
                    <i class="bi bi-receipt"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark facturas-borrador-badge">0</span>
                    <small>Facturas</small>
                </a>
                <a data-aviso="borrador" class="cmg-icon-update notas-credito-borrador-icon d-none" href="<?= $base ?>/modulos/notas_credito">
                    <i class="bi bi-file-earmark-minus"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark notas-credito-borrador-badge">0</span>
                    <small>N/C</small>
                </a>
                <a data-aviso="borrador" class="cmg-icon-update guias-remision-borrador-icon d-none" href="<?= $base ?>/modulos/guias_remision">
                    <i class="bi bi-truck"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark guias-remision-borrador-badge">0</span>
                    <small>Guías</small>
                </a>
                <a class="cmg-icon-update ordenes-compra-borrador-icon d-none" href="<?= $base ?>/modulos/ordenes-compra">
                    <i class="bi bi-cart-plus"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark ordenes-compra-borrador-badge">0</span>
                    <small>Órdenes</small>
                </a>
                <a data-aviso="borrador" class="cmg-icon-update liquidaciones-borrador-icon d-none" href="<?= $base ?>/modulos/liquidacion-compra">
                    <i class="bi bi-file-earmark-text"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark liquidaciones-borrador-badge">0</span>
                    <small>Liquida.</small>
                </a>
                <a data-aviso="borrador" class="cmg-icon-update retenciones-compras-borrador-icon d-none" href="<?= $base ?>/modulos/retenciones_compras">
                    <i class="bi bi-percent"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark retenciones-compras-borrador-badge">0</span>
                    <small>Reten.</small>
                </a>
                <a data-aviso="borrador" class="cmg-icon-update carwash-borrador-icon d-none" href="<?= $base ?>/modulos/car-wash">
                    <i class="bi bi-car-front"></i>
                    <span class="position-absolute badge rounded-pill bg-warning text-dark carwash-borrador-badge">0</span>
                    <small>Car-Wash</small>
                </a>
                <a class="cmg-icon-update whatsapp-unread-icon d-none" href="<?= $base ?>/modulos/whatsapp-chat">
                    <i class="bi bi-whatsapp"></i>
                    <span class="position-absolute badge rounded-pill bg-danger text-white whatsapp-unread-badge">0</span>
                    <small>WhatsApp</small>
                </a>
                <a class="cmg-icon-update soporte-bandeja-icon d-none" href="<?= $base ?>/modulos/soporte-chat">
                    <i class="bi bi-headset"></i>
                    <span class="position-absolute badge rounded-pill bg-danger text-white soporte-bandeja-badge">0</span>
                    <small>Soporte</small>
                </a>
                <a class="cmg-icon-update crm-bandeja-icon d-none" href="<?= $base ?>/modulos/bandeja_social">
                    <i class="bi bi-instagram"></i>
                    <span class="position-absolute badge rounded-pill bg-danger text-white crm-bandeja-badge">0</span>
                    <small>Instagram</small>
                </a>
                <a class="cmg-icon-update crm-actividades-icon d-none" href="<?= $base ?>/modulos/crm">
                    <i class="bi bi-kanban"></i>
                    <span class="position-absolute badge rounded-pill bg-danger text-white crm-actividades-badge">0</span>
                    <small>CRM</small>
                </a>
                <a href="#" data-bs-toggle="modal" data-bs-target="#modalSubmodulosNuevos" class="cmg-submod-nuevos-icon d-none">
                    <i class="bi bi-stars"></i>
                    <span class="position-absolute badge rounded-pill bg-success cmg-submod-nuevos-badge">0</span>
                    <small>Nuevos</small>
                </a>
                <?php if (\App\Helpers\Permisos::puedeVer('modulos/ia-soporte')): ?>
                <a href="<?= $base ?>/modulos/ia-soporte" target="_blank" rel="noopener" title="IA Soporte">
                    <i class="bi bi-robot"></i>
                    <small>IA</small>
                </a>
                <?php endif; ?>
                <?php if (\App\Helpers\Permisos::puedeVer('modulos/caja-pos')): ?>
                <a href="<?= $base ?>/modulos/caja-pos" target="_blank" rel="noopener" title="Punto de Venta">
                    <i class="bi bi-cash-coin"></i>
                    <small>POS</small>
                </a>
                <?php endif; ?>
                <?php if (\App\Helpers\Permisos::puedeVer('modulos/mesas')): ?>
                <a href="<?= $base ?>/modulos/mesas/tablero" target="_blank" rel="noopener" title="Restaurante">
                    <i class="fa-solid fa-utensils"></i>
                    <small>Mesas</small>
                </a>
                <?php endif; ?>
                <a href="<?= htmlspecialchars($urlManual) ?>" target="_blank" rel="noopener" title="Manual del sistema">
                    <i class="bi bi-journal-bookmark-fill"></i>
                    <small>Manual</small>
                </a>
                <a href="<?= $urlVideos ?>" target="_blank" rel="noopener" title="<?= $tituloVideos ?>">
                    <i class="bi bi-play-btn-fill"></i>
                    <small>Videos</small>
                </a>
                <a href="<?= $base ?>/config" title="Ajustes">
                    <i class="bi bi-gear-fill"></i>
                    <small>Ajustes</small>
                </a>
                <a href="<?= $base ?>/perfil" title="Mi perfil">
                    <i class="bi bi-person-fill"></i>
                    <small>Perfil</small>
                </a>
                <a href="<?= rtrim($base ?? BASE_URL ?? '', '/') ?>/auth/logout" title="Cerrar sesión">
                    <i class="bi bi-box-arrow-right text-danger"></i>
                    <small>Salir</small>
                </a>
            </div>
        </div>

        <!-- Módulos Móvil (Acordeón) -->
        <div class="bg-white">
            <div class="accordion accordion-flush cmg-offcanvas-menu-accordion" id="accordionMobileMenu">
                <?php 
                $modulosMovil = array_values(array_filter($menuModulos ?? [], fn($m) => !empty($m['submodulos'] ?? [])));
                foreach ($modulosMovil as $index => $mod): 
                    $headingId = "flush-heading" . $index;
                    $collapseId = "flush-collapse" . $index;
                ?>
                <div class="accordion-item">
                    <h2 class="accordion-header" id="<?= $headingId ?>">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#<?= $collapseId ?>" aria-expanded="false" aria-controls="<?= $collapseId ?>">
                            <i class="<?= htmlspecialchars(iconoClase($mod['icono_modulo'] ?? '')) ?> me-2"></i>
                            <?= htmlspecialchars($mod['nombre_modulo'] ?? '') ?>
                        </button>
                    </h2>
                    <div id="<?= $collapseId ?>" class="accordion-collapse collapse" aria-labelledby="<?= $headingId ?>" data-bs-parent="#accordionMobileMenu">
                        <div class="accordion-body">
                            <div class="list-group list-group-flush">
                                <?php foreach ($mod['submodulos'] as $sub):
                                    $href = $sub['ruta'] ?? '#';
                                    // Pantallas standalone del POS: pestaña nueva, igual que
                                    // los botones de arriba (ver rutaAbrePestanaNueva()).
                                    $nuevaPestana = rutaAbrePestanaNueva($sub['ruta'] ?? '');
                                    if ($href !== '#' && !preg_match('#^https?://#', $href) && !str_starts_with($href, '/')) {
                                        $href = rtrim($base, '/') . '/' . ltrim($href, '/');
                                    }
                                ?>
                                <a href="<?= htmlspecialchars($href) ?>"<?= $nuevaPestana ? ' target="_blank" rel="noopener"' : '' ?> class="list-group-item list-group-item-action">
                                    <i class="<?= htmlspecialchars(iconoClase($sub['icono_submodulo'] ?? '')) ?> me-2"></i>
                                    <?= htmlspecialchars($sub['nombre_submodulo'] ?? '') ?>
                                </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal: submódulos nuevos asignados sin visitar -->
<div class="modal fade" id="modalSubmodulosNuevos" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-stars text-success me-1"></i> Módulos nuevos asignados</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-0">
                <ul class="list-group list-group-flush" id="cmg-submod-nuevos-list">
                    <li class="list-group-item text-muted small text-center py-4">Sin novedades.</li>
                </ul>
            </div>
            <div class="modal-footer py-2 d-none" id="cmg-submod-nuevos-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="cmg-submod-nuevos-marcar-todos">
                    <i class="bi bi-check2-all"></i> Marcar todos como vistos
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: tareas vencidas y por vencer. Lo abre la campana del menú móvil; en
     escritorio la misma lista va en el desplegable de la campana. -->
<div class="modal fade" id="modalTareasAlertas" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-bell-fill text-danger me-1"></i> Tareas vencidas y por vencer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-0 cmg-tareas-lista"></div>
            <div class="modal-footer py-2">
                <a href="<?= $base ?>/config/tareas-obligaciones" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-list-check"></i> Ver todas las tareas
                </a>
            </div>
        </div>
    </div>
</div>

<script>
    // Safari/iOS FIX: Mover el offcanvas y los modales al final del body para escapar
    // de cualquier restricción de position: sticky del header padre.
    document.addEventListener("DOMContentLoaded", function() {
        ['offcanvasMobileMenu', 'modalSubmodulosNuevos', 'modalTareasAlertas'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el && el.parentNode !== document.body) {
                document.body.appendChild(el);
            }
        });
    });
    // Las funciones de contadores del navbar viven ahora UNIFICADAS dentro del
    // DOMContentLoaded de más abajo (window.CMG_refreshContadores + alias de
    // compatibilidad). Ya no hay 10 fetch/setInterval separados.

    // Actualizar botón de favorito cuando cambia la empresa seleccionada
    function actualizarBtnFavorito() {
        var idEmpresaActual = document.getElementById('input-id-empresa');
        var idEmpresaFavorita = <?= (int)($idEmpresaFavorita ?? 0) ?>;
        var btnFavorito = document.getElementById('btn-favorito-global');

        if (idEmpresaActual && btnFavorito) {
            var esFavorita = parseInt(idEmpresaActual.value) === idEmpresaFavorita;

            if (esFavorita) {
                btnFavorito.classList.remove('bi-star', 'text-white-50');
                btnFavorito.classList.add('bi-star-fill', 'text-warning');
                btnFavorito.title = 'Esta es tu empresa favorita';
            } else {
                btnFavorito.classList.remove('bi-star-fill', 'text-warning');
                btnFavorito.classList.add('bi-star', 'text-white-50');
                btnFavorito.title = 'Marcar como empresa favorita';
            }
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        // Actualizar favorito cuando se selecciona una empresa
        var inputEmpresas = document.getElementById('input-empresas');
        if (inputEmpresas) {
            inputEmpresas.addEventListener('change', actualizarBtnFavorito);
        }

        // Actualizar al cargar la página
        actualizarBtnFavorito();

        // ===== Contadores del navbar: endpoint UNIFICADO + caché (APCu) + refresco por foco/evento =====
        // Mapa: clave JSON del contador => selectores del icono/enlace y de su badge.
        const CMG_CONTADORES_MAP = {
            tareas_alertas:               { icon: '.tareas-alertas-link',               badge: '.tareas-alertas-badge' },
            mis_finanzas:                 { icon: '.mis-finanzas-icon',                 badge: '.mis-finanzas-badge' },
            pedidos_pendientes:           { icon: '.pedidos-pendientes-icon',           badge: '.pedidos-pendientes-badge' },
            facturas_borrador:            { icon: '.facturas-borrador-icon',            badge: '.facturas-borrador-badge' },
            liquidaciones_borrador:       { icon: '.liquidaciones-borrador-icon',       badge: '.liquidaciones-borrador-badge' },
            retenciones_compras_borrador: { icon: '.retenciones-compras-borrador-icon', badge: '.retenciones-compras-borrador-badge' },
            notas_credito_borrador:       { icon: '.notas-credito-borrador-icon',       badge: '.notas-credito-borrador-badge' },
            guias_remision_borrador:      { icon: '.guias-remision-borrador-icon',      badge: '.guias-remision-borrador-badge' },
            factura_express_pendientes:   { icon: '.factura-express-pendientes-icon',   badge: '.factura-express-pendientes-badge' },
            firmas_por_atender:           { icon: '.firmas-por-atender-icon',           badge: '.firmas-por-atender-badge' },
            ordenes_compra_borrador:      { icon: '.ordenes-compra-borrador-icon',      badge: '.ordenes-compra-borrador-badge' },
            carwash_borrador:             { icon: '.carwash-borrador-icon',             badge: '.carwash-borrador-badge' },
            whatsapp_unread:              { icon: '.whatsapp-unread-icon',              badge: '.whatsapp-unread-badge' },
            // CRM: conversaciones de Instagram sin leer (suyas o sin asignar) y actividades vencidas a su cargo.
            crm_bandeja_sin_leer:         { icon: '.crm-bandeja-icon',                  badge: '.crm-bandeja-badge' },
            crm_actividades_vencidas:     { icon: '.crm-actividades-icon',              badge: '.crm-actividades-badge' },
            // Bandeja del equipo de soporte (solo la reciben los agentes).
            soporte_bandeja:              { icon: '.soporte-bandeja-icon',              badge: '.soporte-bandeja-badge' },
            // Respuestas sin leer del usuario: no tiene ícono en el navbar, pinta
            // el badge de la burbuja de soporte (partials/soporte_widget.php).
            soporte_sin_leer:             { icon: '.soporte-sinleer-icon',              badge: '.soporte-sinleer-badge' }
        };

        // «Pagos reportados» (opción del menú del ícono de suscripciones y tile móvil): abre el
        // modal en la página actual; su JS se carga al primer clic.
        document.addEventListener('click', function(e) {
            const w = e.target.closest('[data-susc-pagos-reportados]');
            if (!w) return;
            e.preventDefault();
            const oc = w.closest('.offcanvas.show');
            if (oc && window.bootstrap) { bootstrap.Offcanvas.getOrCreateInstance(oc).hide(); }
            const base = <?= json_encode($base) ?>;
            if (typeof window.SUSC_abrirPagosReportados === 'function') {
                window.SUSC_abrirPagosReportados(base);
                return;
            }
            const s = document.createElement('script');
            s.src = base + '/js/modulos/suscripciones_pagos_reportados.js?v=<?= asset_ver('/js/modulos/suscripciones_pagos_reportados.js') ?>';
            s.onload = function() { window.SUSC_abrirPagosReportados(base); };
            s.onerror = function() { window.location.href = base + '/modulos/suscripciones'; };
            document.head.appendChild(s);
        });

        let CMG_contadoresEnVuelo = false;
        window.CMG_refreshContadores = async function() {
            if (CMG_contadoresEnVuelo) return; // evita solapar peticiones
            CMG_contadoresEnVuelo = true;
            try {
                const resp = await fetch('<?= $base ?>/contadores/navbarAjax', { headers: { 'Accept': 'application/json' } });
                // 401 = la sesión ya no existe en el servidor. Antes esto se ignoraba
                // y el usuario seguía en pantalla hasta que intentara algo; ahora se
                // trata igual que una sesión desplazada (la función vive en
                // partials/scripts.php).
                if (resp.status === 401) {
                    if (typeof window.CMG_sesionCerrada === 'function') window.CMG_sesionCerrada();
                    return;
                }
                if (!resp.ok) return;
                const data = await resp.json();
                // Sesión desplazada por otro dispositivo: este endpoint absorbió el
                // sondeo que hacía scripts.php contra /auth/verificar-sesion.
                if (data && data.sesion_activa === false) {
                    if (typeof window.CMG_sesionCerrada === 'function') window.CMG_sesionCerrada();
                    return;
                }
                if (!data || !data.ok || !data.contadores) return;
                const c = data.contadores;
                Object.keys(CMG_CONTADORES_MAP).forEach(function(key) {
                    const sel    = CMG_CONTADORES_MAP[key];
                    const count  = parseInt(c[key] || 0, 10);
                    const icons  = document.querySelectorAll(sel.icon);
                    const badges = document.querySelectorAll(sel.badge);
                    if (count > 0) {
                        badges.forEach(function(b){ b.textContent = count > 99 ? '99+' : count; });
                        icons.forEach(function(i){ i.classList.remove('d-none'); });
                    } else {
                        icons.forEach(function(i){ i.classList.add('d-none'); });
                    }
                });

                // Chat de WhatsApp: el ícono NO depende del contador. Quien tiene el
                // módulo asignado en esta empresa lo ve siempre —es una bandeja de
                // conversación, se entra también a escribir— y el badge rojo aparece
                // solo cuando hay mensajes sin leer. El bucle de arriba ya lo ocultó
                // por tener el contador en 0: aquí se corrige.
                if (c.whatsapp_acceso) {
                    const nWa = parseInt(c.whatsapp_unread || 0, 10);
                    document.querySelectorAll('.whatsapp-unread-icon').forEach(function(i){
                        i.classList.remove('d-none');
                        i.setAttribute('title', nWa > 0
                            ? 'WhatsApp sin leer'
                            : 'Chat de WhatsApp — sin mensajes nuevos');
                    });
                    document.querySelectorAll('.whatsapp-unread-badge').forEach(function(b){
                        b.textContent = nWa > 99 ? '99+' : nWa;
                        b.classList.toggle('d-none', nWa <= 0);
                    });
                }

                // Bandeja de soporte: el ícono NO depende del contador. Si el usuario
                // tiene asignado el Chat de Soporte (en esta empresa o en cualquier
                // otra suya), el acceso queda siempre a la vista; el badge rojo solo
                // aparece cuando hay consultas por atender. El bucle de arriba ya lo
                // ocultó por tener el contador en 0: aquí se corrige.
                if (c.soporte_agente) {
                    const nSop = parseInt(c.soporte_bandeja || 0, 10);
                    document.querySelectorAll('.soporte-bandeja-icon').forEach(function(i){
                        i.classList.remove('d-none');
                        i.setAttribute('title', nSop > 0
                            ? 'Consultas de soporte por atender'
                            : 'Chat de Soporte — sin consultas pendientes');
                    });
                    document.querySelectorAll('.soporte-bandeja-badge').forEach(function(b){
                        b.textContent = nSop > 99 ? '99+' : nSop;
                        b.classList.toggle('d-none', nSop <= 0);
                    });
                }

                // Novedad SRI (documentos devueltos/no autorizados/con error): total + desglose por tipo
                const nov = c.novedad_sri || {};
                const tiposNov = ['facturas', 'liquidaciones', 'retenciones_compras', 'notas_credito', 'guias_remision'];
                let totalNov = 0;
                tiposNov.forEach(function(tipo) {
                    const n = parseInt(nov[tipo] || 0, 10);
                    totalNov += n;
                    document.querySelectorAll('.cmg-nov-badge-' + tipo).forEach(function(b){ b.textContent = n > 99 ? '99+' : n; });
                    document.querySelectorAll('.cmg-nov-item[data-nov="' + tipo + '"]').forEach(function(it){
                        if (n > 0) it.classList.remove('d-none'); else it.classList.add('d-none');
                    });
                });
                document.querySelectorAll('.cmg-novedad-sri-total').forEach(function(b){ b.textContent = totalNov > 99 ? '99+' : totalNov; });
                document.querySelectorAll('.cmg-novedad-sri-wrap').forEach(function(w){
                    if (totalNov > 0) w.classList.remove('d-none'); else w.classList.add('d-none');
                });

                // Empresas del sistema sin controladora / sin suscripción (nivel 3, empresa que vende).
                const empSusc = c.empresas_suscripcion || {};
                let totalEmpSusc = 0;
                ['sin_controladora', 'sin_suscripcion', 'susc_por_asignar'].forEach(function(tipo) {
                    const n = parseInt(empSusc[tipo] || 0, 10);
                    totalEmpSusc += n;
                    document.querySelectorAll('.cmg-empsusc-badge-' + tipo).forEach(function(b){ b.textContent = n > 99 ? '99+' : n; });
                    document.querySelectorAll('.cmg-empsusc-item[data-empsusc="' + tipo + '"]').forEach(function(it){
                        it.classList.toggle('d-none', n <= 0);
                    });
                });
                document.querySelectorAll('.cmg-empsusc-total').forEach(function(b){ b.textContent = totalEmpSusc > 99 ? '99+' : totalEmpSusc; });
                document.querySelectorAll('.cmg-empsusc-wrap').forEach(function(w){ w.classList.toggle('d-none', totalEmpSusc <= 0); });

                // Cheques posfechados por cobrar: badge = total (rojo si alguno ya cumplió su
                // fecha sin Fecha Banco; amarillo si solo hay por vencer) + desglose con montos.
                const chq = c.cheques_posfechados || null;
                const fmtChq = function(v) {
                    return '$' + Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                };
                const pintarBadgeChq = function(b, n, urgente) {
                    b.textContent = n > 99 ? '99+' : n;
                    b.classList.remove('bg-warning', 'text-dark', 'bg-danger', 'text-white');
                    if (urgente) { b.classList.add('bg-danger', 'text-white'); }
                    else { b.classList.add('bg-warning', 'text-dark'); }
                };
                let chqTotal = 0, chqUrgente = false;
                ['recibidos', 'emitidos'].forEach(function(grupo) {
                    const g = (chq && chq[grupo]) || {};
                    const listos = parseInt(g.listos || 0, 10);
                    const porVencer = parseInt(g.por_vencer || 0, 10);
                    chqTotal += listos + porVencer;
                    if (listos > 0) chqUrgente = true;
                    [['listos', listos, g.monto_listos], ['por_vencer', porVencer, g.monto_por_vencer]].forEach(function(t) {
                        document.querySelectorAll('.cmg-chq-item[data-chq="' + grupo + '-' + t[0] + '"]').forEach(function(it) {
                            it.classList.toggle('d-none', t[1] <= 0);
                            const b = it.querySelector('.cmg-chq-badge');
                            if (b) b.textContent = t[1] > 99 ? '99+' : t[1];
                            const m = it.querySelector('.cmg-chq-monto');
                            if (m) {
                                m.textContent = t[0] === 'por_vencer'
                                    ? fmtChq(t[2]) + ' · próximos ' + (chq ? chq.dias_por_vencer : '') + ' días'
                                    : fmtChq(t[2]) + ' · sin Fecha Banco';
                            }
                        });
                    });
                    // Ficha móvil por grupo (recibidos / emitidos)
                    document.querySelectorAll('.cmg-chq-tile[data-chq-tile="' + grupo + '"]').forEach(function(tile) {
                        tile.classList.toggle('d-none', (listos + porVencer) <= 0);
                        const b = tile.querySelector('.cmg-chq-tile-badge');
                        if (b) pintarBadgeChq(b, listos + porVencer, listos > 0);
                        tile.setAttribute('title', 'Cheques ' + grupo + ': ' + listos + ' con fecha cumplida · ' + porVencer + ' por vencer');
                    });
                });
                document.querySelectorAll('.cmg-cheques-total').forEach(function(b) { pintarBadgeChq(b, chqTotal, chqUrgente); });
                document.querySelectorAll('.cmg-cheques-wrap').forEach(function(w) { w.classList.toggle('d-none', chqTotal <= 0); });

                // Suscripción del sistema (empresa activa): por vencer / vencida
                const susc = c.suscripcion || null;
                const suscWraps = document.querySelectorAll('.cmg-suscripcion-wrap');
                if (susc) {
                    const dias = parseInt(susc.dias, 10);
                    const vencida = susc.estado === 'vencida' || dias < 0;
                    const enRevision = !!susc.en_revision;
                    const esUrgente = vencida || dias < 15; // rojo si <15 días o vencida
                    document.querySelectorAll('.cmg-suscripcion-badge').forEach(function(b) {
                        b.classList.remove('bg-warning', 'text-dark', 'bg-danger', 'text-white', 'bg-info');
                        if (enRevision) {
                            // Pago reportado por el cliente: sin alarma mientras se revisa.
                            b.innerHTML = '<i class="bi bi-hourglass-split"></i>';
                            b.classList.add('bg-info', 'text-dark');
                            return;
                        }
                        b.textContent = vencida ? '!' : String(dias);
                        if (esUrgente) { b.classList.add('bg-danger', 'text-white'); }
                        else { b.classList.add('bg-warning', 'text-dark'); }
                    });
                    const titulo = enRevision
                        ? 'Pago de la suscripción reportado: EN REVISIÓN — clic para ver el detalle'
                        : vencida
                        ? (susc.motivo === 'pendiente'
                            ? 'La suscripción DE ESTA EMPRESA está VENCIDA: hay un pago pendiente — clic para ver el detalle'
                            : 'La suscripción DE ESTA EMPRESA está VENCIDA — clic para ver el detalle')
                        : (dias === 0
                            ? 'La suscripción DE ESTA EMPRESA vence HOY — clic para ver el detalle'
                            : ('La suscripción DE ESTA EMPRESA vence en ' + dias + (dias === 1 ? ' día' : ' días') + ' — clic para ver el detalle'));
                    suscWraps.forEach(function(w) { w.classList.remove('d-none'); w.setAttribute('title', titulo); });
                } else {
                    suscWraps.forEach(function(w) { w.classList.add('d-none'); });
                }

                // Suscripciones de clientes (empresa administradora): vencidas / por vencer
                const sg = c.suscripciones_gestion || null;
                const sgWraps = document.querySelectorAll('.cmg-suscgest-wrap');
                const sgRepTiles = document.querySelectorAll('.cmg-suscrep-tile');
                if (sg) {
                    const sgV = parseInt(sg.vencidas || 0, 10);
                    const sgP = parseInt(sg.por_vencer || 0, 10);
                    const sgR = parseInt(sg.reportados || 0, 10);
                    const sgCtrl = !!sg.controladora;
                    const sgT = parseInt(sg.total || (sgV + sgP), 10) + sgR;
                    document.querySelectorAll('.cmg-suscgest-badge').forEach(function(b) {
                        b.textContent = sgT > 99 ? '99+' : sgT;
                        // En la controladora el ícono sale aunque no haya nada: sin número.
                        b.classList.toggle('d-none', sgT === 0);
                        b.classList.remove('bg-warning', 'text-dark', 'bg-danger', 'text-white');
                        if (sgV > 0 || sgR > 0) { b.classList.add('bg-danger', 'text-white'); }
                        else { b.classList.add('bg-warning', 'text-dark'); }
                    });
                    const sgDet = sgV + ' vencida' + (sgV === 1 ? '' : 's') + ' · ' + sgP + ' por vencer';
                    document.querySelectorAll('.cmg-suscgest-detalle').forEach(function(d) { d.textContent = sgDet; });
                    document.querySelectorAll('.cmg-suscrep-badge').forEach(function(b) {
                        b.textContent = sgR > 99 ? '99+' : sgR;
                        b.classList.toggle('d-none', sgR === 0);
                    });
                    let sgTit = 'Suscripciones DE CLIENTES: ' + sgDet;
                    if (sgR > 0) { sgTit += ' · ' + sgR + ' pago' + (sgR === 1 ? '' : 's') + ' reportado' + (sgR === 1 ? '' : 's') + ' por revisar'; }
                    sgTit += sgCtrl ? ' — clic para ver las opciones' : ' — clic para gestionarlas';
                    sgWraps.forEach(function(w) {
                        w.classList.remove('d-none');
                        w.setAttribute('title', sgTit);
                    });
                    // Escritorio: con «Pagos reportados» el ícono despliega el menú; si no, es
                    // un enlace directo a Suscripciones.
                    document.querySelectorAll('.cmg-suscgest-toggle').forEach(function(t) {
                        if (sgCtrl) { t.setAttribute('data-bs-toggle', 'dropdown'); }
                        else {
                            if (window.bootstrap) { const dd = bootstrap.Dropdown.getInstance(t); if (dd) { dd.hide(); dd.dispose(); } }
                            t.removeAttribute('data-bs-toggle');
                        }
                    });
                    // Móvil: tile propio para «Pagos reportados».
                    sgRepTiles.forEach(function(t) { t.classList.toggle('d-none', !sgCtrl); });
                } else {
                    sgWraps.forEach(function(w) { w.classList.add('d-none'); });
                    sgRepTiles.forEach(function(t) { t.classList.add('d-none'); });
                }

                // Firma electrónica (empresa activa): sin firma / por caducar / caducada
                const firma = c.firma || null;
                const firmaWraps = document.querySelectorAll('.cmg-firma-wrap');
                if (firma) {
                    let txt, esUrgente, titulo;
                    if (firma.estado === 'sin_firma') {
                        txt = '!'; esUrgente = true;
                        titulo = 'No hay firma electrónica configurada — clic para instalarla';
                    } else {
                        const dias = parseInt(firma.dias, 10);
                        const caducada = firma.estado === 'caducada' || dias < 0;
                        esUrgente = caducada || dias < 15; // rojo si <15 días o caducada
                        txt = caducada ? '!' : String(dias);
                        titulo = caducada
                            ? 'Firma electrónica CADUCADA — clic para renovarla'
                            : ('Firma electrónica por caducar en ' + dias + (dias === 1 ? ' día' : ' días') + ' — clic para ver el detalle');
                    }
                    document.querySelectorAll('.cmg-firma-badge').forEach(function(b) {
                        b.textContent = txt;
                        b.classList.remove('bg-warning', 'text-dark', 'bg-danger', 'text-white');
                        if (esUrgente) { b.classList.add('bg-danger', 'text-white'); }
                        else { b.classList.add('bg-warning', 'text-dark'); }
                    });
                    firmaWraps.forEach(function(w) { w.classList.remove('d-none'); w.setAttribute('title', titulo); });
                } else {
                    firmaWraps.forEach(function(w) { w.classList.add('d-none'); });
                }

                // Asistente por WhatsApp: créditos del mes (empresa) y tope del modo compartido (nivel 3).
                // Badge = % usado; rojo al 100 %.
                [[c.asistente_creditos || null, '.cmg-asis-wrap', '.cmg-asis-badge', function(a) {
                    return a.saldo <= 0
                        ? 'Asistente por WhatsApp: se acabaron los créditos del mes — clic para ver el consumo'
                        : ('Asistente por WhatsApp: usado el ' + a.usado_pct + '% de los créditos del mes (quedan ' + a.saldo + ') — clic para ver el consumo');
                  }],
                 [c.asistente_tope || null, '.cmg-asistope-wrap', '.cmg-asistope-badge', function(a) {
                    const sol = a.solicitudes > 0 ? (a.solicitudes + ' solicitud(es) de paquete de créditos por atender') : '';
                    if (a.alerta_tope === false) { return 'Asistente compartido: ' + sol; }
                    return 'Asistente compartido: gastado US$ ' + Number(a.costo).toFixed(2) + ' de US$ ' + Number(a.tope).toFixed(2) + ' este mes (' + a.usado_pct + '%)' + (sol ? ' · ' + sol : '');
                  }]
                ].forEach(function(cfg) {
                    const a = cfg[0];
                    const wraps = document.querySelectorAll(cfg[1]);
                    if (!a) { wraps.forEach(function(w) { w.classList.add('d-none'); }); return; }
                    const soloSolicitudes = a.alerta_tope === false && a.solicitudes > 0;
                    const lleno = !soloSolicitudes && (a.usado_pct >= 100 || (a.saldo !== undefined && a.saldo <= 0));
                    document.querySelectorAll(cfg[2]).forEach(function(b) {
                        b.textContent = soloSolicitudes ? String(a.solicitudes) : (Math.min(a.usado_pct, 100) + '%');
                        b.classList.remove('bg-warning', 'text-dark', 'bg-danger', 'text-white');
                        b.classList.add(lleno ? 'bg-danger' : 'bg-warning', lleno ? 'text-white' : 'text-dark');
                    });
                    const titulo = cfg[3](a);
                    wraps.forEach(function(w) { w.classList.remove('d-none'); w.setAttribute('title', titulo); });
                });

                // Campana de tareas: tooltip con el desglose (vencidas vs por vencer). Va en el
                // enlace que despliega la lista, no en su contenedor, para que no aparezca al
                // pasar el mouse por la lista abierta.
                const td = c.tareas_detalle || null;
                if (td) {
                    const v = parseInt(td.vencidas || 0, 10);
                    const p = parseInt(td.por_vencer || 0, 10);
                    const titTareas = v + ' vencida' + (v === 1 ? '' : 's') + ' · ' + p + ' por vencer — clic para verlas';
                    document.querySelectorAll('.tareas-alertas-toggle').forEach(function(l) { l.setAttribute('title', titTareas); });
                }

                // Submódulos nuevos asignados (sin visitar): badge + lista del modal.
                CMG_renderSubmodulosNuevos(Array.isArray(c.submodulos_nuevos) ? c.submodulos_nuevos : []);
            } catch (e) {}
            finally { CMG_contadoresEnVuelo = false; }
        };

        // Ruta MVC actual (ej. "modulos/clientes"), para detectar si el usuario ya
        // entró a alguno de sus submódulos nuevos.
        function CMG_rutaActual() {
            var base = '<?= $base ?>';
            var path = window.location.pathname;
            if (base && path.indexOf(base) === 0) path = path.slice(base.length);
            var partes = path.split('/').filter(Boolean);
            return partes.slice(0, 2).join('/').toLowerCase();
        }

        var CMG_submodNuevosYaMarcados = {};
        function CMG_marcarSubmoduloVisto(ruta) {
            if (CMG_submodNuevosYaMarcados[ruta]) return;
            CMG_submodNuevosYaMarcados[ruta] = true;
            var fd = new FormData();
            fd.append('ruta', ruta);
            fetch('<?= $base ?>/contadores/marcarSubmoduloVistoAjax', {
                method: 'POST', body: fd, credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            }).catch(function() {});
        }

        // Pinta el badge + la lista del modal, y marca como visto el submódulo si
        // el usuario ya está parado en su ruta (así el aviso desaparece al entrar).
        function CMG_renderSubmodulosNuevos(lista) {
            var rutaActual = CMG_rutaActual();
            var pendientes = lista.filter(function(item) {
                var ruta = String(item.ruta || '').toLowerCase().replace(/^\/+/, '');
                if (ruta === rutaActual) {
                    CMG_marcarSubmoduloVisto(item.ruta);
                    return false;
                }
                return true;
            });

            var iconos = document.querySelectorAll('.cmg-submod-nuevos-icon');
            var badges = document.querySelectorAll('.cmg-submod-nuevos-badge');
            if (pendientes.length > 0) {
                badges.forEach(function(b) { b.textContent = pendientes.length > 99 ? '99+' : pendientes.length; });
                iconos.forEach(function(i) { i.classList.remove('d-none'); });
            } else {
                iconos.forEach(function(i) { i.classList.add('d-none'); });
            }

            var lista_el = document.getElementById('cmg-submod-nuevos-list');
            var footer_el = document.getElementById('cmg-submod-nuevos-footer');
            if (!lista_el) return;
            if (pendientes.length === 0) {
                lista_el.innerHTML = '<li class="list-group-item text-muted small text-center py-4">Sin novedades.</li>';
                if (footer_el) footer_el.classList.add('d-none');
                return;
            }
            if (footer_el) footer_el.classList.remove('d-none');
            var base = '<?= $base ?>';
            lista_el.innerHTML = pendientes.map(function(item) {
                var href = String(item.ruta || '#');
                if (href !== '#' && !/^https?:\/\//.test(href) && href.charAt(0) !== '/') {
                    href = base.replace(/\/+$/, '') + '/' + href.replace(/^\/+/, '');
                }
                var nombre = escapeHtmlNav(item.nombre_submodulo || '');
                var modulo = escapeHtmlNav(item.nombre_modulo || '');
                return '<a href="' + href + '" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">'
                    + '<span><i class="bi bi-stars text-success me-2"></i>' + nombre + '</span>'
                    + '<span class="badge bg-light text-muted border">' + modulo + '</span>'
                    + '</a>';
            }).join('');
        }

        function escapeHtmlNav(s) {
            var d = document.createElement('div');
            d.textContent = s == null ? '' : String(s);
            return d.innerHTML;
        }

        var btnMarcarTodosSubmod = document.getElementById('cmg-submod-nuevos-marcar-todos');
        if (btnMarcarTodosSubmod) {
            btnMarcarTodosSubmod.addEventListener('click', function() {
                btnMarcarTodosSubmod.disabled = true;
                fetch('<?= $base ?>/contadores/marcarTodosSubmodulosVistosAjax', {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(function() { window.CMG_refreshContadores(); })
                .catch(function() {})
                .finally(function() { btnMarcarTodosSubmod.disabled = false; });
            });
        }

        // ===== Campana de tareas: lista de vencidas y por vencer =====
        // La lista NO viaja en el sondeo de 5 s: se pide cada vez que se abre el
        // desplegable (escritorio) o su modal (móvil), y se pinta igual en ambos.
        function CMG_etiquetaDiasTarea(grupo, dias) {
            if (grupo === 'vencidas') {
                return dias < 0 ? 'Hace ' + (-dias) + (dias === -1 ? ' día' : ' días') : 'Vencida';
            }
            if (dias === 0) return 'Vence hoy';
            if (dias === 1) return 'Vence mañana';
            return 'En ' + dias + ' días';
        }

        function CMG_htmlGrupoTareas(grupo, titulo, icono, color, datos) {
            const total = parseInt((datos && datos.total) || 0, 10);
            if (total <= 0) return '';
            const items = Array.isArray(datos.items) ? datos.items : [];
            let html = '<div class="cmg-tareas-grupo text-' + color + '"><i class="bi ' + icono + ' me-1"></i>' + titulo + ' (' + total + ')</div>';
            items.forEach(function(t) {
                const dias  = parseInt(t.dias, 10);
                const fecha = String(t.fecha || '').slice(0, 10).split('-').reverse().join('-'); // d-m-Y
                html += '<a href="#" class="cmg-tarea-item" data-id="' + parseInt(t.id, 10) + '">'
                    + '<span class="cmg-tarea-item__texto">'
                    +   '<span class="cmg-tarea-item__titulo">' + escapeHtmlNav(t.obligacion || 'Tarea') + '</span>'
                    +   '<span class="cmg-tarea-item__cliente">' + escapeHtmlNav(t.cliente) + '</span>'
                    + '</span>'
                    + '<span class="cmg-tarea-item__cuando">'
                    +   '<span class="fw-semibold text-' + color + '">' + CMG_etiquetaDiasTarea(grupo, dias) + '</span>'
                    +   '<span class="text-muted">' + escapeHtmlNav(fecha) + '</span>'
                    + '</span>'
                    + '</a>';
            });
            const resto = total - items.length;
            if (resto > 0) {
                html += '<div class="cmg-tareas-resto">y ' + resto + ' más en Tareas y Obligaciones</div>';
            }
            return html;
        }

        let CMG_tareasListaEnVuelo = false;
        function CMG_cargarTareasAlertas() {
            const listas = document.querySelectorAll('.cmg-tareas-lista');
            if (!listas.length || CMG_tareasListaEnVuelo) return;
            CMG_tareasListaEnVuelo = true;
            const pintar = function(html) { listas.forEach(function(l) { l.innerHTML = html; }); };
            pintar('<div class="text-center text-muted small py-4"><span class="spinner-border spinner-border-sm me-2"></span>Cargando…</div>');
            fetch('<?= $base ?>/contadores/tareasAlertasAjax', { headers: { 'Accept': 'application/json' } })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (!d || !d.ok) throw new Error('sin datos');
                    const html = CMG_htmlGrupoTareas('vencidas', 'Vencidas', 'bi-exclamation-circle-fill', 'danger', d.vencidas)
                               + CMG_htmlGrupoTareas('por_vencer', 'Por vencer', 'bi-hourglass-split', 'warning-emphasis', d.por_vencer);
                    pintar(html || '<div class="text-center text-muted small py-4">No tienes tareas vencidas ni por vencer.</div>');
                })
                .catch(function() {
                    pintar('<div class="text-center text-danger small py-4">No se pudo cargar la lista de tareas.</div>');
                })
                .finally(function() { CMG_tareasListaEnVuelo = false; });
        }

        // Avisos personales de Mis Finanzas: los mismos que cuenta el ícono.
        function CMG_cargarAvisosFinanzas() {
            const lista = document.querySelector('.cmg-finanzas-lista');
            if (!lista) return;
            const aviso = function(t, c) { lista.innerHTML = '<div class="text-center text-' + c + ' small py-4 px-3">' + t + '</div>'; };
            aviso('<span class="spinner-border spinner-border-sm me-2"></span>Cargando…', 'muted');
            fetch('<?= $base ?>/modulos/mis-finanzas/avisosAjax', { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (!d || !d.ok) throw new Error('sin datos');
                    const l = d.avisos || [];
                    document.querySelectorAll('.mis-finanzas-badge').forEach(function(b) { b.textContent = l.length > 99 ? '99+' : l.length; });
                    if (!l.length) return aviso('No tiene nada por atender hoy.', 'muted');
                    lista.innerHTML = l.map(function(x) {
                        const fecha = String(x.fecha).split('-').reverse().join('-'); // d-m-Y
                        return '<a class="dropdown-item d-flex justify-content-between align-items-start gap-2 border-bottom py-2 small" style="white-space:normal;" href="<?= $base ?>/modulos/mis-finanzas" onclick="sessionStorage.setItem(\'mf_tab\',\'situacion\')">'
                            + '<span><span class="d-block fw-semibold"><i class="bi ' + escapeHtmlNav(x.icono) + ' me-1 text-muted"></i>' + escapeHtmlNav(x.nombre) + '</span><span class="d-block text-muted">' + escapeHtmlNav(x.texto) + '</span></span>'
                            + '<span class="text-end text-nowrap">' + (x.monto === null ? '' : '<span class="d-block fw-semibold text-' + (x.entra ? 'success' : 'body') + '">$' + Number(x.monto).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</span>')
                            + '<span class="d-block text-' + (x.vencido ? 'danger' : 'muted') + '">' + (x.vencido ? 'Venció ' : '') + fecha + '</span></span></a>';
                    }).join('');
                })
                .catch(function() { aviso('No se pudo cargar la lista. Abra Mis Finanzas para verla.', 'danger'); });
        }

        // Se recarga en cada apertura, así nunca muestra una tarea ya atendida.
        document.addEventListener('show.bs.dropdown', function(e) {
            if (e.target && e.target.closest && e.target.closest('.cmg-finanzas-wrap')) CMG_cargarAvisosFinanzas();
            if (e.target && e.target.closest && e.target.closest('.cmg-tareas-alertas-wrap')) CMG_cargarTareasAlertas();
        });
        const modalTareasAlertas = document.getElementById('modalTareasAlertas');
        if (modalTareasAlertas) modalTareasAlertas.addEventListener('show.bs.modal', CMG_cargarTareasAlertas);

        // Clic en una tarea de la lista: abrir su ficha en Tareas y Obligaciones.
        document.addEventListener('click', function(e) {
            const item = e.target && e.target.closest ? e.target.closest('.cmg-tarea-item[data-id]') : null;
            if (!item) return;
            e.preventDefault();
            CMG_abrirTarea(parseInt(item.getAttribute('data-id'), 10), !item.closest('.modal'));
        });

        function CMG_abrirTarea(id, desdeDesplegable) {
            if (!(id > 0)) return;
            // Ya en Tareas y Obligaciones: se abre ahí mismo, sin recargar. Desde el modal
            // del menú móvil se navega igual, para no apilar ese modal, el offcanvas y la ficha.
            if (desdeDesplegable && typeof window.abrirTareaPorId === 'function') {
                window.abrirTareaPorId(id);
                return;
            }
            // Desde otra pantalla: el id viaja en sesión y se navega a la URL limpia
            // (ver TareasObligacionesController::tareasEntrarAjax). Si falla, igual se
            // llega al módulo, solo que sin abrir la ficha.
            const fd = new FormData();
            fd.append('id', id);
            fetch('<?= $base ?>/config/tareas-obligaciones?action=tareas-entrar', {
                method: 'POST', body: fd, credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .catch(function() {})
            .finally(function() { window.location.href = '<?= $base ?>/config/tareas-obligaciones'; });
        }

        // Avisos que abren su módulo YA FILTRADO (data-aviso="borrador" | "novedad_sri" |
        // "sin_controladora" | "sin_suscripcion"):
        // el filtro viaja en sesión (/contadores/filtroAvisoAjax) y se navega a la URL
        // limpia del módulo, que lo aplica en su buscador (estado:borrador / sri:novedad).
        // Si la petición falla, igual se abre el módulo, solo que sin filtro.
        document.addEventListener('click', function(e) {
            var a = e.target.closest ? e.target.closest('a[data-aviso]') : null;
            if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
            var href = a.getAttribute('href') || '';
            var base = '<?= $base ?>';
            var ruta = href.indexOf(base + '/') === 0 ? href.slice(base.length + 1) : '';
            if (!ruta) return;
            e.preventDefault();
            var fd = new FormData();
            fd.append('ruta', ruta);
            fd.append('aviso', a.getAttribute('data-aviso'));
            fetch(base + '/contadores/filtroAvisoAjax', {
                method: 'POST', body: fd, credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .catch(function() {})
            .finally(function() { window.location.href = href; });
        });

        // Compatibilidad: las funciones antiguas ahora refrescan TODO vía el endpoint unificado.
        window.updateTareasBadge =
        window.updatePedidosPendientesBadge =
        window.updateFacturasBorradorBadge =
        window.updateLiquidacionesBorradorBadge =
        window.updateRetencionesComprasBorradorBadge =
        window.updateNotasCreditoBorradorBadge =
        window.updateGuiasRemisionBorradorBadge =
        window.updateFacturaExpressPendientesBadge =
        window.updateOrdenesCompraBorradorBadge =
        window.updateWhatsappUnreadBadge = window.CMG_refreshContadores;

        // Carga inicial
        window.CMG_refreshContadores();

        // ── Modal de vigencia de la suscripción del sistema ─────────────────
        // Sale una vez por ingreso / cambio de empresa si está vencida (incluye un
        // período con saldo pendiente) o a ≤ 2 días; el clic en el aviso del navbar
        // lo abre siempre. Datos: ContadoresController::avisoSuscripcionAjax.
        (function() {
            const base = '<?= $base ?>';
            const esc = function(t) {
                const d = document.createElement('div');
                d.textContent = t == null ? '' : String(t);
                return d.innerHTML;
            };
            const fecha = function(f) {
                const p = String(f || '').split('-');
                return p.length === 3 ? p[2] + '-' + p[1] + '-' + p[0] : esc(f);
            };
            const dinero = function(v) {
                return '$ ' + Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            };

            const fechaHora = function(f) {
                const s = String(f || '');
                return fecha(s.substring(0, 10)) + (s.length > 10 ? ' ' + esc(s.substring(11, 19)) : '');
            };

            // Bloque «Reportar pago»: estado del último reporte + formulario (mensaje y
            // comprobante). Datos: SuscripcionReportePagoService vía avisoSuscripcionAjax.
            function htmlReporte(v, d) {
                const rep = v.reporte || null;
                const est = rep ? rep.estado : '';
                let html = '';
                if (est === 'en_revision') {
                    html += '<div class="alert alert-info py-2 px-3 mb-2" style="font-size:.82rem;"><i class="bi bi-hourglass-split me-1"></i>'
                         +  'Reportaste el pago el <strong>' + fechaHora(rep.fecha) + '</strong>' + (rep.usuario ? ' (' + esc(rep.usuario) + ')' : '')
                         +  '. Lo estamos revisando; mientras tanto no verás este aviso al ingresar.</div>';
                } else if (est === 'aceptado') {
                    html += '<div class="alert alert-success py-2 px-3 mb-2" style="font-size:.82rem;"><i class="bi bi-check-circle me-1"></i>'
                         +  'Verificamos el pago que reportaste el <strong>' + fechaHora(rep.fecha) + '</strong>'
                         +  '. En breve quedará registrado; no verás este aviso al ingresar.</div>';
                } else if (est === 'rechazado') {
                    html += '<div class="alert alert-danger py-2 px-3 mb-2" style="font-size:.82rem;"><i class="bi bi-x-circle me-1"></i>'
                         +  'El pago que reportaste el <strong>' + fechaHora(rep.fecha) + '</strong> fue rechazado.'
                         +  (rep.motivo ? '<div class="mt-1"><strong>Motivo:</strong> ' + esc(rep.motivo).replace(/\n/g, '<br>') + '</div>' : '')
                         +  '</div>';
                } else if (est === 'sin_respuesta') {
                    html += '<div class="alert alert-warning py-2 px-3 mb-2" style="font-size:.82rem;"><i class="bi bi-clock-history me-1"></i>'
                         +  'Reportaste el pago el <strong>' + fechaHora(rep.fecha) + '</strong> y aún no lo hemos confirmado. Puedes volver a enviarlo.</div>';
                }
                if (!d.puede_reportar) {
                    return html;
                }
                const oculto = est === 'en_revision' || est === 'aceptado';
                if (oculto) {
                    html += '<a href="#" class="small" data-susc-rep-abrir><i class="bi bi-chat-left-text me-1"></i>Enviar otro mensaje o comprobante</a>';
                }
                html += '<div class="border rounded-3 p-2 bg-light' + (oculto ? ' d-none' : '') + '" data-susc-rep-form>'
                     +    '<div class="fw-semibold mb-1" style="font-size:.82rem;"><i class="bi bi-send me-1 text-success"></i>¿Ya pagaste? Envíanos el comprobante</div>'
                     +    '<textarea class="form-control form-control-sm mb-2" rows="3" maxlength="2000" data-susc-rep-mensaje placeholder="Escribe un mensaje (opcional si adjuntas el comprobante)" style="font-size:.8rem;"></textarea>'
                     +    '<input type="file" class="form-control form-control-sm mb-1" data-susc-rep-archivo accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" style="font-size:.8rem;">'
                     +    '<div class="text-muted mb-2" style="font-size:.72rem;">PDF o imagen (JPG, PNG, WEBP), máximo ' + (parseInt(d.max_mb, 10) || 5) + ' MB. '
                     +      'Mientras revisamos tu pago no verás este aviso (máximo ' + (parseInt(d.dias_revision, 10) || 3) + ' días).</div>'
                     +    '<div class="alert alert-danger py-1 px-2 mb-2 d-none" data-susc-rep-error style="font-size:.78rem;"></div>'
                     +    '<div class="text-end"><button type="button" class="btn btn-sm btn-success" data-susc-rep-enviar data-max-bytes="' + ((parseInt(d.max_mb, 10) || 5) * 1048576) + '"><i class="bi bi-send me-1"></i>Enviar</button></div>'
                     +  '</div>';
                return html;
            }

            // Envío del reporte: bandera «en curso» antes del primer await y clave de guardado
            // única por apertura del modal (§8: un guardado = un registro).
            function prepararReporte(modal) {
                const form = modal.querySelector('[data-susc-rep-form]');
                if (!form) return;
                const token = typeof window.CMG_nuevoTokenGuardado === 'function'
                    ? window.CMG_nuevoTokenGuardado()
                    : String(Date.now()) + Math.random().toString(36).slice(2, 10);
                const abrir = modal.querySelector('[data-susc-rep-abrir]');
                if (abrir) {
                    abrir.addEventListener('click', function(e) {
                        e.preventDefault();
                        form.classList.remove('d-none');
                        abrir.classList.add('d-none');
                    });
                }
                const btn = form.querySelector('[data-susc-rep-enviar]');
                const err = form.querySelector('[data-susc-rep-error]');
                let enviando = false;
                btn.addEventListener('click', function() {
                    if (enviando) return;
                    const mensaje = form.querySelector('[data-susc-rep-mensaje]').value.trim();
                    const archivo = form.querySelector('[data-susc-rep-archivo]').files[0] || null;
                    const fallo = function(t) {
                        err.textContent = t;
                        err.classList.remove('d-none');
                    };
                    err.classList.add('d-none');
                    if (!mensaje && !archivo) { fallo('Escribe un mensaje o adjunta el comprobante de pago.'); return; }
                    if (archivo && archivo.size > (parseInt(btn.dataset.maxBytes, 10) || 5 * 1048576)) { fallo('El archivo pesa demasiado.'); return; }

                    enviando = true;
                    btn.disabled = true;
                    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Enviando…';
                    const fd = new FormData();
                    fd.append('mensaje', mensaje);
                    if (archivo) fd.append('comprobante', archivo);
                    fd.append('token_guardado', token);
                    fetch(base + '/contadores/reportarPagoSuscripcionAjax', { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } })
                        .then(function(r) { return r.json(); })
                        .then(function(res) {
                            if (!res || !res.ok) { throw new Error((res && res.mensaje) || 'No se pudo enviar el reporte.'); }
                            // Registrado: no se reactiva el botón; el formulario se reemplaza por la confirmación.
                            form.outerHTML = '<div class="alert alert-success py-2 px-3 mb-0" style="font-size:.82rem;"><i class="bi bi-check-circle me-1"></i>' + esc(res.mensaje) + '</div>';
                            modal.querySelectorAll('[data-susc-rep-abrir], .alert-info, .alert-danger:not([data-susc-rep-error]), .alert-warning').forEach(function(x) { x.remove(); });
                            if (typeof window.CMG_refreshContadores === 'function') { window.CMG_refreshContadores(true); }
                        })
                        .catch(function(e) {
                            fallo(e && e.message ? e.message : 'Error de conexión. Inténtalo de nuevo.');
                            enviando = false;
                            btn.disabled = false;
                            btn.innerHTML = '<i class="bi bi-send me-1"></i>Enviar';
                        });
                });
            }

            function pintar(v, d) {
                const puedeVerDetalle = !!d.puede_ver_detalle;
                const dias = parseInt(v.dias, 10) || 0;
                const vencida = v.estado === 'vencida';
                const enRevision = !!v.en_revision;
                const color = enRevision ? 'info' : (vencida || dias <= 0 ? 'danger' : 'warning');
                const titulo = enRevision ? 'Pago de la suscripción en revisión'
                    : vencida ? 'Suscripción vencida'
                    : (dias === 0 ? 'Tu suscripción vence hoy'
                    : 'Tu suscripción vence en ' + dias + (dias === 1 ? ' día' : ' días'));

                let filas = '';
                if (v.empresa) {
                    filas += '<tr><td class="text-muted text-nowrap pe-3" style="width:1%;">Empresa</td><td class="fw-semibold">' + esc(v.empresa)
                          + (v.ruc ? ' <span class="text-muted">(' + esc(v.ruc) + ')</span>' : '') + '</td></tr>';
                }
                if (v.fecha_periodo && v.fecha_periodo !== v.fecha) {
                    filas += '<tr><td class="text-muted text-nowrap pe-3" style="width:1%;">' + (v.motivo === 'pendiente' ? 'Período facturado el' : 'Próximo cobro') + '</td><td>' + fecha(v.fecha_periodo) + '</td></tr>';
                }
                filas += '<tr><td class="text-muted text-nowrap pe-3" style="width:1%;">' + (vencida ? 'Venció el' : 'Fecha límite de pago') + '</td><td class="fw-semibold">' + fecha(v.fecha) + '</td></tr>';
                if (dias < 0) {
                    filas += '<tr><td class="text-muted text-nowrap pe-3" style="width:1%;">Días de atraso</td><td class="fw-bold text-danger">' + Math.abs(dias) + '</td></tr>';
                } else if (dias > 0) {
                    filas += '<tr><td class="text-muted text-nowrap pe-3" style="width:1%;">Días restantes</td><td class="fw-bold text-' + color + '">' + dias + '</td></tr>';
                }
                if (v.motivo === 'pendiente' && v.saldo !== null && v.saldo !== undefined) {
                    filas += '<tr><td class="text-muted text-nowrap pe-3" style="width:1%;">Saldo pendiente</td><td class="fw-bold text-danger">' + dinero(v.saldo) + '</td></tr>';
                    if (v.documento) {
                        const mas = (parseInt(v.documentos_pendientes, 10) || 1) - 1;
                        filas += '<tr><td class="text-muted text-nowrap pe-3" style="width:1%;">Documento</td><td>' + esc(v.documento)
                              + (mas > 0 ? ' <span class="text-muted">y ' + mas + ' más</span>' : '') + '</td></tr>';
                    }
                } else if (v.motivo === 'pendiente') {
                    filas += '<tr><td class="text-muted text-nowrap pe-3" style="width:1%;">Pago</td><td class="fw-bold text-danger">Período pendiente de pago</td></tr>';
                }
                if (v.periodicidad) {
                    filas += '<tr><td class="text-muted text-nowrap pe-3" style="width:1%;">Periodicidad</td><td>' + esc(v.periodicidad) + '</td></tr>';
                }

                const mensaje = enRevision
                    ? 'Recibimos tu reporte de pago y lo estamos revisando. Si lo confirmamos, este aviso desaparecerá.'
                    : vencida
                    ? 'Tu suscripción al sistema está vencida. Realiza el pago lo antes posible para mantener tu servicio activo. Si ya pagaste, envíanos el comprobante desde aquí.'
                    : 'Realiza el pago antes de la fecha de vencimiento para mantener tu servicio activo sin interrupciones.';

                let modal = document.getElementById('cmgModalVigenciaSuscripcion');
                if (modal) { modal.remove(); }
                modal = document.createElement('div');
                modal.id = 'cmgModalVigenciaSuscripcion';
                modal.className = 'modal fade';
                modal.tabIndex = -1;
                modal.setAttribute('aria-hidden', 'true');
                modal.innerHTML =
                    '<div class="modal-dialog modal-dialog-centered">'
                  +   '<div class="modal-content border-0 shadow">'
                  +     '<div class="modal-header bg-' + color + (color === 'danger' ? ' text-white' : ' text-dark') + ' py-2">'
                  +       '<h5 class="modal-title fs-6 fw-bold"><i class="bi bi-shield-exclamation me-2"></i>' + esc(titulo) + '</h5>'
                  +     '</div>'
                  +     '<div class="modal-body">'
                  +       '<p class="mb-3" style="font-size:.85rem;">' + esc(mensaje) + '</p>'
                  +       '<table class="table table-sm mb-0" style="font-size:.82rem;"><tbody>' + filas + '</tbody></table>'
                  +       '<div class="mt-3">' + htmlReporte(v, d) + '</div>'
                  +     '</div>'
                  +     '<div class="modal-footer py-2">'
                  +       (puedeVerDetalle ? '<a href="' + base + '/modulos/empresa" class="btn btn-sm btn-outline-secondary me-auto"><i class="bi bi-building me-1"></i>Ver detalle</a>' : '')
                  +       '<button type="button" class="btn btn-sm btn-primary" data-bs-dismiss="modal">Entendido</button>'
                  +     '</div>'
                  +   '</div>'
                  + '</div>';
                document.body.appendChild(modal);
                prepararReporte(modal);
                if (window.bootstrap && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modal).show();
                }
            }

            window.CMG_avisoSuscripcion = function(forzar) {
                return fetch(base + '/contadores/avisoSuscripcionAjax' + (forzar ? '?forzar=1' : ''), { headers: { 'Accept': 'application/json' } })
                    .then(function(r) { return r.ok ? r.json() : null; })
                    .then(function(d) {
                        if (d && d.mostrar && d.vigencia) { pintar(d.vigencia, d); }
                        else if (forzar) { window.location.href = base + '/modulos/empresa'; }
                    })
                    .catch(function() {});
            };

            // Clic en el aviso del navbar (escritorio y menú móvil): abre el modal.
            document.addEventListener('click', function(e) {
                const a = e.target.closest ? e.target.closest('[data-aviso-suscripcion]') : null;
                if (!a) return;
                e.preventDefault();
                const oc = a.closest('.offcanvas');
                if (oc && window.bootstrap && bootstrap.Offcanvas) {
                    const inst = bootstrap.Offcanvas.getInstance(oc);
                    if (inst) inst.hide();
                }
                window.CMG_avisoSuscripcion(true);
            });

            <?php if (!empty($_SESSION[\App\Services\VigenciaSuscripcionService::CLAVE_SESION])): ?>
            window.CMG_avisoSuscripcion(false);
            <?php endif; ?>
        })();
        // Un solo ciclo de sondeo, SOLO con la pestaña visible (ahorra peticiones en
        // pestañas de fondo).
        //
        // 30 s, no 5. Estaba en 5 s y eso eran 12 peticiones por minuto y por pestaña
        // abierta, cuando la caché del servidor dura 30 s: 5 de cada 6 devolvían el
        // mismo valor ya cacheado, gastando un arranque de PHP y una conexión a la BD
        // para nada. Y no hace falta más frecuencia porque los cambios PROPIOS ya se
        // reflejan al instante: el hook global de fetch (más abajo) refresca los
        // contadores después de cada guardado/anulación/eliminación en cualquier
        // módulo. Este sondeo solo cubre lo que hacen OTROS usuarios de la empresa,
        // y para eso 30 s sobra.
        setInterval(function() {
            if (document.visibilityState === 'visible') window.CMG_refreshContadores();
        }, 30000);
        // Refresco inmediato al volver a la pestaña / ventana
        document.addEventListener('visibilitychange', function() {
            if (document.visibilityState === 'visible') window.CMG_refreshContadores();
        });
        window.addEventListener('focus', window.CMG_refreshContadores);
        // Refresco tras acciones del usuario: document.dispatchEvent(new Event('cmg:contadores'))
        document.addEventListener('cmg:contadores', window.CMG_refreshContadores);

        // Hook GLOBAL (todos los módulos): tras cualquier petición de ESCRITURA que
        // termine OK (guardar/anular/eliminar/procesar/…), refresca los avisos.
        // Así el badge aparece/desaparece al instante sin tocar el JS de cada módulo.
        (function() {
            if (window.__cmgFetchHook) return;
            window.__cmgFetchHook = true;
            const _fetch = window.fetch;
            const RE_ESCRITURA = /(guardar|anular|eliminar|borrar|procesar|aprobar|rechazar|autorizar|emitir|enviar|reactivar|cambiarestado)/i;
            const RE_EXCLUIR   = /(preferencia|favorit|guardarvista|navbarajax|contadores)/i;
            let deb = null;
            window.fetch = function() {
                const args = arguments;
                const p = _fetch.apply(this, args);
                try {
                    const url = (typeof args[0] === 'string') ? args[0] : (args[0] && args[0].url) || '';
                    if (RE_ESCRITURA.test(url) && !RE_EXCLUIR.test(url)) {
                        p.then(function(resp) {
                            if (resp && resp.ok) {
                                clearTimeout(deb);
                                deb = setTimeout(function() {
                                    document.dispatchEvent(new Event('cmg:contadores'));
                                }, 400); // debounce: agrupa ráfagas de guardados
                            }
                        }).catch(function() {});
                    }
                } catch (e) {}
                return p;
            };
        })();

                const btnMobileSearchToggle = document.getElementById('btn-mobile-search-toggle');
        const searchWrap = document.getElementById('cmg-nav-search-wrap');
        const searchInputEl = document.getElementById('cmg-nav-search');
        if (btnMobileSearchToggle && searchWrap) {
            btnMobileSearchToggle.addEventListener('click', function(e) {
                e.stopPropagation(); // Prevenir que el click se propague
                searchWrap.classList.toggle('expanded');
                if (searchWrap.classList.contains('expanded')) {
                    setTimeout(() => searchInputEl.focus(), 100);
                } else {
                    const searchResults = document.getElementById('cmg-nav-search-results');
                    if(searchResults) searchResults.classList.remove('show');
                }
            });
            // Ocultar buscador si se hace clic fuera de él en móvil
            document.addEventListener('click', function(e) {
                if (window.innerWidth < 992 && searchWrap.classList.contains('expanded')) {
                    if (!searchWrap.contains(e.target)) {
                        searchWrap.classList.remove('expanded');
                        const searchResults = document.getElementById('cmg-nav-search-results');
                        if(searchResults) searchResults.classList.remove('show');
                    }
                }
            });
        }

                // Lógica del buscador de módulos
        const searchInput = document.getElementById('cmg-nav-search');
        const searchResults = document.getElementById('cmg-nav-search-results');
        const portal = document.getElementById('cmg-dropdown-portal');
        const modulos = <?= json_encode($flatModulos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        if (searchInput && searchResults && portal) {
            const updatePosition = () => {
                const rect = searchInput.getBoundingClientRect();
                const width = window.innerWidth < 992 ? (window.innerWidth - 20) : 300;

                searchResults.style.top = (rect.bottom + 6) + 'px';
                searchResults.style.backgroundColor = '#ffffff'; // Asegurar fondo blanco sólido
                searchResults.style.opacity = '1';

                if (window.innerWidth < 992) {
                    searchResults.style.left = '10px';
                    searchResults.style.width = width + 'px';
                } else {
                    // Alineado al input (aprox 280-300px)
                    searchResults.style.left = (rect.right - 300) + 'px';
                    searchResults.style.width = '300px';
                }
            };

            const normalize = (str) => {
                return str.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();
            };
            // Los nombres vienen de la BD: se escapan antes de armar el HTML de los resultados.
            const escHtml = (s) => String(s ?? '').replace(/[&<>"']/g, c => (
                { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
            ));

            searchInput.addEventListener('input', function() {
                const queryStr = this.value.trim();
                if (queryStr.length === 0) {
                    searchResults.innerHTML = '';
                    searchResults.classList.remove('show');
                    return;
                }

                const queryWords = normalize(queryStr).split(/\s+/);
                
                const filtered = modulos.filter(m => {
                    const title = normalize(m.title);
                    const path = normalize(m.path);
                    const combined = title + ' ' + path;
                    
                    // Cada palabra de la consulta debe estar presente en el título o ruta
                    return queryWords.every(word => combined.includes(word));
                }).slice(0, 10);

                if (filtered.length === 0) {
                    searchResults.innerHTML = '<div class="p-3 text-center text-muted small bg-white" style="background:#fff !important; opacity:1 !important;">No se encontraron resultados</div>';
                } else {
                    searchResults.innerHTML = filtered.map(m => `
                    <a href="${escHtml(m.url)}" class="cmg-search-result-item bg-white" style="background:#fff !important; opacity:1 !important;">
                        <div class="cmg-search-result-icon">
                            <i class="${escHtml(m.icon)}"></i>
                        </div>
                        <div class="cmg-search-result-content">
                            <span class="cmg-search-result-title">${escHtml(m.title)}</span>
                            <span class="cmg-search-result-path">${escHtml(m.path)}</span>
                        </div>
                    </a>
                `).join('');
                }

                if (!portal.contains(searchResults)) {
                    portal.appendChild(searchResults);
                }
                updatePosition();
                searchResults.classList.add('show');
            });

            document.addEventListener('click', function(e) {
                if (!searchInput.contains(e.target) && !searchResults.contains(e.target)) {
                    searchResults.classList.remove('show');
                }
            });

            window.addEventListener('resize', () => {
                if (searchResults.classList.contains('show')) updatePosition();
            });
            window.addEventListener('scroll', () => {
                if (searchResults.classList.contains('show')) updatePosition();
            }, true);

            searchInput.addEventListener('keydown', function(e) {
                const items = searchResults.querySelectorAll('.cmg-search-result-item');
                const current = searchResults.querySelector('.cmg-search-result-item.active');
                let index = Array.from(items).indexOf(current);

                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    const next = items[index + 1] || items[0];
                    items.forEach(i => i.classList.remove('active'));
                    if (next) next.classList.add('active');
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    const prev = items[index - 1] || items[items.length - 1];
                    items.forEach(i => i.classList.remove('active'));
                    if (prev) prev.classList.add('active');
                } else if (e.key === 'Enter') {
                    const active = searchResults.querySelector('.cmg-search-result-item.active');
                    if (active) {
                        e.preventDefault();
                        window.location.href = active.href;
                    } else if (items.length > 0) {
                        window.location.href = items[0].href;
                    }
                } else if (e.key === 'Escape') {
                    searchResults.classList.remove('show');
                    searchInput.blur();
                }
            });

            // Atajo global: "/" enfoca el buscador de módulos
            document.addEventListener('keydown', function(e) {
                if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;

                // No interferir si el usuario está escribiendo en un campo editable
                const ae = document.activeElement;
                const tag = ae ? ae.tagName : '';
                if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (ae && ae.isContentEditable)) return;

                // No interferir si hay un modal abierto (creación/edición de registros)
                if (document.querySelector('.modal.show')) return;

                e.preventDefault();

                // En móvil el buscador puede estar colapsado: expandirlo antes de enfocar
                const wrap = document.getElementById('cmg-nav-search-wrap');
                if (wrap && window.innerWidth < 992) wrap.classList.add('expanded');

                searchInput.focus();
                searchInput.select();
            });
        }
    });
</script>