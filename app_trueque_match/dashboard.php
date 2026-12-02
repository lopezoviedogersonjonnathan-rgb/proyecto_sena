<?php
/*
 * =============================================
 * TRUEQUE MATCH — dashboard.php
 * Muestra datos reales del usuario logueado
 * Gerson Jonnathan López Oviedo | Ficha 3186647
 * =============================================
 */

// session_start() activa las sesiones
// Es como abrir la caja donde guardamos
// los datos del usuario que inició sesión
session_start();

// Si no hay sesión activa significa que
// el usuario no ha iniciado sesión
// Lo mandamos al login de inmediato
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit();
}

// Incluimos la conexión a la BD
// Los .. significan "subir una carpeta"
// porque conexion.php está en proyecto_sena/
include('../conexion.php');

// Guardamos el ID del usuario en una variable
// para usarlo en todas las consultas
$usuario_id     = $_SESSION['usuario_id'];
$usuario_nombre = $_SESSION['usuario_nombre'];
// =============================================
// CONSULTA 0: Traer el teléfono actual del usuario
// No se guarda en la sesión al loguearse, así que
// lo traemos aquí para poder precargarlo en el
// modal de "Editar perfil"
// =============================================
$r_telefono = mysqli_query($conexion,
    "SELECT telefono FROM usuario WHERE id_usuario = $usuario_id"
);
$usuario_telefono = mysqli_fetch_assoc($r_telefono)['telefono'] ?? '';
// =============================================
// CONSULTA 1: Contar mis ofertas
// COUNT(*) cuenta cuántas filas devuelve
// WHERE filtra solo las ofertas de este usuario
// =============================================
$r_ofertas = mysqli_query($conexion,
    "SELECT COUNT(*) AS total FROM oferta
     WHERE id_usuario = $usuario_id"
);
$total_ofertas = mysqli_fetch_assoc($r_ofertas)['total'];

// =============================================
// CONSULTA 2: Contar mis trueques
// Buscamos trueques donde el usuario propone
// O donde el usuario recibe (por eso el OR)
// =============================================
$r_trueques = mysqli_query($conexion,
    "SELECT COUNT(*) AS total FROM trueque
     WHERE id_usuario_propone = $usuario_id
     OR id_usuario_recibe = $usuario_id"
);
$total_trueques = mysqli_fetch_assoc($r_trueques)['total'];

// =============================================
// CONSULTA 3: Mi reputación promedio
// COALESCE devuelve 0 si no hay evaluaciones
// AVG calcula el promedio de los puntajes
// =============================================
$r_rep = mysqli_query($conexion,
    "SELECT COALESCE(AVG(e.puntaje), 0) AS promedio
     FROM evaluacion e
     JOIN trueque t ON e.id_trueque = t.id_trueque
     WHERE t.id_usuario_propone = $usuario_id
     OR t.id_usuario_recibe = $usuario_id"
);
$reputacion = number_format(mysqli_fetch_assoc($r_rep)['promedio'], 1);

// =============================================
// CONSULTA 4: Mis favoritos guardados
// =============================================
$r_favs = mysqli_query($conexion,
    "SELECT COUNT(*) AS total FROM usuario_oferta
     WHERE id_usuario = $usuario_id"
);
$total_favs = mysqli_fetch_assoc($r_favs)['total'];

// =============================================
// CONSULTA 5: Mis trueques pendientes
// para mostrarlos en la tabla del dashboard
// =============================================
$r_pendientes = mysqli_query($conexion,
    "SELECT t.*,
            o1.titulo AS oferta_propone,
            o1.categoria AS cat_propone,
            o2.titulo AS oferta_recibe,
            o2.categoria AS cat_recibe,
            u.nombre  AS nombre_otro_usuario
     FROM trueque t 
     JOIN oferta o1 ON t.id_oferta_propone = o1.id_oferta
     JOIN oferta o2 ON t.id_oferta_recibe  = o2.id_oferta
     JOIN usuario u ON (
         CASE
             WHEN t.id_usuario_propone = $usuario_id
             THEN t.id_usuario_recibe
             ELSE t.id_usuario_propone
         END = u.id_usuario
     )
          WHERE t.id_usuario_propone = $usuario_id
     OR t.id_usuario_recibe = $usuario_id
     ORDER BY t.fecha_propuesta DESC
     LIMIT 5"
);

// =============================================
// CONSULTA 5B: TODOS mis trueques (sin límite)
// para la página completa "Mis Trueques"
// =============================================
$r_todos_trueques = mysqli_query($conexion,
    "SELECT t.*,
            o1.titulo AS oferta_propone,
            o1.categoria AS cat_propone,
            o2.titulo AS oferta_recibe,
            o2.categoria AS cat_recibe,
            u.nombre  AS nombre_otro_usuario,
            e.puntaje AS mi_evaluacion
     FROM trueque t
     JOIN oferta o1 ON t.id_oferta_propone = o1.id_oferta
     JOIN oferta o2 ON t.id_oferta_recibe  = o2.id_oferta
     JOIN usuario u ON (
         CASE
             WHEN t.id_usuario_propone = $usuario_id
             THEN t.id_usuario_recibe
             ELSE t.id_usuario_propone
         END = u.id_usuario
     )
     LEFT JOIN evaluacion e ON e.id_trueque = t.id_trueque AND e.id_usuario = $usuario_id
     WHERE t.id_usuario_propone = $usuario_id
     OR t.id_usuario_recibe = $usuario_id
     ORDER BY t.fecha_propuesta DESC"
);
// Lo pasamos a un array de PHP para poder contar por estado y recorrerlo varias veces
$todos_trueques = [];
if ($r_todos_trueques) {
    while ($fila = mysqli_fetch_assoc($r_todos_trueques)) {
        $todos_trueques[] = $fila;
    }
}
$conteo_estado = ['pendiente' => 0, 'aceptado' => 0, 'completado' => 0, 'cancelado' => 0];
foreach ($todos_trueques as $tt) {
    if (isset($conteo_estado[$tt['estado']])) $conteo_estado[$tt['estado']]++;
}

// =============================================
// CONSULTA 6: Notificaciones no leídas
// =============================================
$r_notifs = mysqli_query($conexion,
    "SELECT COUNT(*) AS total FROM notificacion
     WHERE id_usuario = $usuario_id AND leida = 0"
);
$notifs_sin_leer = mysqli_fetch_assoc($r_notifs)['total'];

mysqli_close($conexion);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Trueque Match — Dashboard</title>
<link rel="stylesheet" href="styles.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
.app-layout { display:flex; min-height:100vh; }
.sidebar-nav {
  width:240px; flex-shrink:0;
  background:var(--gris-card);
  border-right:1px solid var(--gris-borde);
  display:flex; flex-direction:column;
  position:sticky; top:0; height:100vh;
  overflow-y:auto;
}
.sidebar-logo {
  padding:24px 20px 16px;
  font-family:var(--font-display);
  font-size:22px; color:var(--rojo-tm);
  letter-spacing:2px;
  border-bottom:1px solid var(--gris-borde);
}
.sidebar-logo span { color:var(--blanco-calido); }
.sidebar-user {
  padding:16px 20px;
  display:flex; align-items:center; gap:12px;
  border-bottom:1px solid var(--gris-borde);
}
.sidebar-menu { flex:1; padding:12px 10px; }
.menu-label { font-size:11px; font-weight:700; color:var(--gris-medio); text-transform:uppercase; letter-spacing:1px; padding:8px 12px 4px; }
.menu-item {
  display:flex; align-items:center; gap:12px;
  padding:10px 12px; border-radius:var(--radius-md);
  color:var(--gris-medio); font-size:14px; font-weight:600;
  cursor:pointer; transition:var(--transition); margin-bottom:2px;
}
.menu-item:hover { background:var(--gris-borde); color:var(--blanco-calido); }
.menu-item.active { background:var(--rojo-light); color:var(--rojo-tm); border:1px solid var(--rojo-border); }
.menu-item i { width:18px; text-align:center; }
.badge-count { margin-left:auto; background:var(--rojo-tm); color:#fff; border-radius:var(--radius-full); padding:1px 7px; font-size:11px; font-weight:800; }
.sidebar-bottom { padding:16px; border-top:1px solid var(--gris-borde); }

/* MAIN */
.main-content { flex:1; overflow-x:hidden; }
.page-header {
  background:var(--gris-card);
  border-bottom:1px solid var(--gris-borde);
  padding:20px 32px;
  display:flex; align-items:center; justify-content:space-between;
  gap:16px; flex-wrap:wrap;
}
.page-title { font-family:var(--font-display); font-size:22px; color:var(--blanco-calido); letter-spacing:1px; }
.page-body { padding:32px; }

/* STATS ROW */
.stats-row { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:32px; }
.stat-card {
  background:var(--gris-card); border:1px solid var(--gris-borde);
  border-radius:var(--radius-lg); padding:20px;
  transition:var(--transition);
}
.stat-card:hover { border-color:var(--rojo-border); transform:translateY(-2px); }
.stat-card-icon { font-size:28px; margin-bottom:10px; }
.stat-card-num { font-family:var(--font-display); font-size:36px; color:var(--rojo-tm); line-height:1; }
.stat-card-label { font-size:12px; color:var(--gris-medio); margin-top:4px; }
.stat-card-delta { font-size:12px; color:var(--verde); margin-top:6px; }

/* OFERTA CARD */
.oferta-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(280px,1fr)); gap:16px; }
.oc {
  background:var(--gris-card); border:1px solid var(--gris-borde);
  border-radius:var(--radius-lg); overflow:hidden; transition:var(--transition);
}
.oc:hover { border-color:var(--rojo-border); transform:translateY(-3px); box-shadow:var(--shadow-glow); }
.oc-img { height:120px; background:var(--gris-borde); display:flex; align-items:center; justify-content:center; font-size:44px; position:relative; }
.oc-body { padding:14px; }
.oc-title { font-weight:700; font-size:14px; margin-bottom:6px; }
.oc-meta { font-size:12px; color:var(--gris-medio); display:flex; align-items:center; gap:8px; }
.oc-footer { padding:12px 14px; border-top:1px solid var(--gris-borde); display:flex; gap:8px; }

/* TRUEQUE ITEM */
.trueque-item {
  background:var(--gris-card); border:1px solid var(--gris-borde);
  border-radius:var(--radius-lg); padding:16px;
  display:flex; align-items:center; gap:14px; margin-bottom:10px;
  transition:var(--transition);
}
.trueque-item:hover { border-color:var(--rojo-border); }
.trueque-exchange { flex:1; display:flex; align-items:center; gap:10px; }
.t-item { font-size:13px; font-weight:600; flex:1; }
.t-arrow { color:var(--rojo-tm); font-size:18px; font-weight:900; }
.trueque-info { text-align:right; }
.trueque-user { font-size:12px; color:var(--gris-medio); margin-top:4px; }

/* CHAT */
.chat-list-item {
  display:flex; align-items:center; gap:12px;
  padding:14px 16px; border-radius:var(--radius-lg);
  cursor:pointer; transition:var(--transition); margin-bottom:6px;
  border:1px solid transparent;
}
.chat-list-item:hover { background:var(--gris-card); border-color:var(--gris-borde); }
.chat-preview { font-size:12px; color:var(--gris-medio); }
.chat-hora { font-size:11px; color:var(--gris-medio); margin-left:auto; flex-shrink:0; }
.chat-window {
  background:var(--gris-card); border:1px solid var(--gris-borde);
  border-radius:var(--radius-lg); height:420px;
  display:flex; flex-direction:column; overflow:hidden;
}
.chat-window-header { padding:14px 18px; border-bottom:1px solid var(--gris-borde); display:flex; align-items:center; gap:10px; }
.chat-messages { flex:1; overflow-y:auto; padding:16px; display:flex; flex-direction:column; gap:10px; }
.msg { max-width:70%; padding:10px 14px; border-radius:var(--radius-md); font-size:13px; line-height:1.5; }
.msg-in { background:var(--gris-borde); color:var(--blanco-calido); align-self:flex-start; border-bottom-left-radius:4px; }
.msg-out { background:var(--rojo-tm); color:#fff; align-self:flex-end; border-bottom-right-radius:4px; }
.chat-input-bar { padding:12px 14px; border-top:1px solid var(--gris-borde); display:flex; gap:8px; }
/* Estrellas del modal de evaluación */
.star-btn { background:none; border:none; font-size:38px; line-height:1; color:var(--gris-borde); padding:0 4px; cursor:pointer; transition:var(--transition); }
.star-btn.on { color:var(--amarillo); }
.chat-layout { height:480px; }
.chat-list { width:280px; flex-shrink:0; overflow-y:auto; }
.chat-layout .chat-window { flex:1; min-width:0; }
.chat-volver { display:none; }
.chat-input-bar input { flex:1; background:var(--gris-borde); border:none; border-radius:var(--radius-full); padding:10px 16px; color:var(--blanco-calido); font-size:13px; }

/* PERFIL */
.profile-header-box {
  background:var(--gris-card); border:1px solid var(--gris-borde);
  border-radius:var(--radius-lg); padding:32px;
  text-align:center; margin-bottom:24px;
}
.profile-stats { display:flex; justify-content:center; gap:32px; margin-top:20px; }
.profile-stat-num { font-family:var(--font-display); font-size:28px; color:var(--rojo-tm); }
.profile-stat-label { font-size:12px; color:var(--gris-medio); }
.menu-item-profile {
  background:var(--gris-card); border:1px solid var(--gris-borde);
  border-radius:var(--radius-md); padding:14px 18px;
  display:flex; align-items:center; gap:12px;
  cursor:pointer; transition:var(--transition); margin-bottom:8px;
}
.menu-item-profile:hover { border-color:var(--rojo-border); }
.menu-item-profile span { font-size:14px; flex:1; }
.menu-item-profile i.arrow { color:var(--gris-medio); }

/* TABS */
.tabs-bar { display:flex; gap:4px; border-bottom:1px solid var(--gris-borde); margin-bottom:24px; }
.tab-btn {
  padding:10px 18px; font-size:13px; font-weight:700;
  color:var(--gris-medio); background:transparent; border:none;
  border-bottom:2px solid transparent; cursor:pointer; transition:var(--transition);
  margin-bottom:-1px;
}
.tab-btn:hover { color:var(--blanco-calido); }
.tab-btn.active { color:var(--rojo-tm); border-bottom-color:var(--rojo-tm); }

/* MODAL NUEVA OFERTA */
.form-cols { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
.cat-selector { display:grid; grid-template-columns:repeat(2,1fr); gap:8px; }
.cat-option {
  background:var(--gris-input); border:1.5px solid var(--gris-borde);
  border-radius:var(--radius-md); padding:12px;
  text-align:center; cursor:pointer; transition:var(--transition); font-size:13px;
}
.cat-option.selected { border-color:var(--rojo-tm); background:var(--rojo-light); color:var(--rojo-tm); }
.cat-option:hover { border-color:var(--gris-medio); }

.menu-toggle, .menu-backdrop { display:none; }
@media(max-width:768px){
  /* En celular el menú lateral se oculta fuera de la pantalla y se abre con el botón ☰ */
  .sidebar-nav { position:fixed; left:0; top:0; z-index:300; transform:translateX(-100%); transition:transform .25s ease; }
  .sidebar-nav.abierto { transform:translateX(0); }
  .menu-backdrop.abierto { display:block; position:fixed; inset:0; background:rgba(0,0,0,.6); z-index:250; }
  .menu-toggle { display:flex; align-items:center; justify-content:center; position:fixed; top:12px; left:12px; z-index:200; width:42px; height:42px; border-radius:10px; background:var(--gris-card); border:1px solid var(--gris-borde); color:var(--blanco-calido); font-size:18px; cursor:pointer; }
  .main-content { padding-top:56px; }
  .stats-row { grid-template-columns:repeat(2,1fr); }
  .page-body { padding:16px; }
  /* CHAT en celular: se ve la lista O la conversación, nunca las dos a la vez */
  .chat-layout { height:calc(100vh - 150px); height:calc(100dvh - 150px); min-height:320px; }
  .chat-list { width:100%; }
  .chat-layout .chat-window { display:none; height:100%; }
  .chat-layout.chat-abierto .chat-list { display:none; }
  .chat-layout.chat-abierto .chat-window { display:flex; }
  .chat-volver { display:inline-flex; }
  /* Franja fija detrás del botón ☰: lo que sube por debajo se oculta y ya no tapa los títulos */
  body::before { content:''; position:fixed; top:0; left:0; right:0; height:56px; background:#111111; z-index:150; }
  /* Tarjetas de trueque en celular: se apilan en filas en vez de salirse por la derecha */
  .trueque-item { flex-wrap:wrap; }
  .trueque-exchange { flex:1 1 100%; }
  .trueque-info { flex:1 1 100%; text-align:left; }
  /* En el Inicio el estado ya sale a la izquierda; se oculta el repetido */
  #sec-home .trueque-info .badge { display:none; }
}
</style>
</head>
<body>
<div class="app-layout">

  <!-- BOTÓN DEL MENÚ (solo se ve en celular) -->
  <button class="menu-toggle" onclick="toggleMenu()" aria-label="Abrir menú"><i class="fa fa-bars"></i></button>
  <div class="menu-backdrop" id="menuBackdrop" onclick="toggleMenu()"></div>

  <!-- SIDEBAR -->
  <nav class="sidebar-nav">
    <div class="sidebar-logo"><img src="LOGO_FINAL.png" alt="Trueque Match" style="height:52px; width:auto;"></div>
    <div class="sidebar-user">
      <div class="avatar avatar-md" id="sidebarAvatar"><?php echo strtoupper(substr($usuario_nombre, 0, 1)); ?></div>
      <div>
        <div style="font-size:14px; font-weight:700;" id="sidebarName"><?php echo $usuario_nombre; ?></div>
        <div style="font-size:12px; color:var(--verde);">● En línea</div>
      </div>
    </div>
    <div class="sidebar-menu">
      <div class="menu-label">Principal</div>
      <div class="menu-item active" onclick="showSection('home')"><i class="fa fa-home"></i> Inicio</div>
      <div class="menu-item" onclick="showSection('ofertas')"><i class="fa fa-tags"></i> Explorar Ofertas</div>
      <div class="menu-item" onclick="showSection('mis-ofertas')"><i class="fa fa-box"></i> Mis Ofertas</div>
      <div class="menu-label">Intercambios</div>
      <div class="menu-item" onclick="showSection('trueques')"><i class="fa fa-exchange-alt"></i> Mis Trueques <?php if ($total_trueques > 0): ?><span class="badge-count"><?php echo $total_trueques; ?></span><?php endif; ?></div>
      <div class="menu-item" onclick="showSection('chat')"><i class="fa fa-comments"></i> Chat</div>
      <div class="menu-label">Cuenta</div>
      <div class="menu-item" onclick="showSection('perfil')"><i class="fa fa-user"></i> Mi Perfil</div>
      <div class="menu-item" onclick="showSection('notificaciones')"><i class="fa fa-bell"></i> Notificaciones</div>
    </div>
    <div class="sidebar-bottom">
      <div class="menu-item" onclick="logout()" style="color:var(--rojo-tm);"><i class="fa fa-sign-out-alt"></i> Cerrar sesión</div>
    </div>
  </nav>

  <!-- MAIN CONTENT -->
  <main class="main-content">

    <!-- ===== SECCIÓN: HOME ===== -->
    <div id="sec-home">
      <div class="page-header">
        <div>
          <div class="page-title">BIENVENIDO, <span id="headerName" style="color:var(--rojo-tm)"><?php echo strtoupper($usuario_nombre); ?></span> 👋</div>
          <div style="font-size:13px; color:var(--gris-medio);">Aquí tienes un resumen de tu actividad</div>
        </div>
        <button class="btn btn-primary" onclick="showModal('modalOferta')"><i class="fa fa-plus"></i> Nueva Oferta</button>
      </div>
      <div class="page-body">
        <div class="stats-row">
          <div class="stat-card" onclick="showSection('mis-ofertas')" style="cursor:pointer;"><div class="stat-card-icon">📦</div><div class="stat-card-num"><?php echo $total_ofertas; ?></div><div class="stat-card-label">Mis Ofertas</div></div>
          <div class="stat-card" onclick="showSection('trueques')" style="cursor:pointer;"><div class="stat-card-icon">🔄</div><div class="stat-card-num"><?php echo $total_trueques; ?></div><div class="stat-card-label">Trueques</div></div>
          <div class="stat-card" onclick="showSection('perfil')" style="cursor:pointer;"><div class="stat-card-icon">⭐</div><div class="stat-card-num"><?php echo $reputacion; ?></div><div class="stat-card-label">Reputación</div></div>
          <div class="stat-card" onclick="showSection('perfil')" style="cursor:pointer;"><div class="stat-card-icon">❤️</div><div class="stat-card-num"><?php echo $total_favs; ?></div><div class="stat-card-label">Favoritos</div></div>
        </div>

        <!-- TRUEQUES PENDIENTES -->
        <div class="flex justify-between items-center mb-md">
          <h3 style="font-family:var(--font-display); font-size:18px; letter-spacing:1px;">TRUEQUES PENDIENTES</h3>
          <button class="btn btn-ghost btn-sm" onclick="showSection('trueques')">Ver todos</button>
        </div>
                <?php
        // Iconos y clases de color según la categoría de la oferta (mismo mapeo que usa el JS del catálogo)
        $iconos_cat = ['producto' => '📦', 'servicio' => '🛠️', 'conocimiento' => '📚', 'experiencia' => '🎭'];
        // Color del badge según el estado real del trueque
        $badge_estado = ['pendiente' => 'badge-yellow', 'aceptado' => 'badge-green', 'completado' => 'badge-blue', 'cancelado' => 'badge-red'];
        $hay_trueques = false;
        ?>
        <?php if ($r_pendientes && mysqli_num_rows($r_pendientes) > 0): ?>
          <?php while ($tr = mysqli_fetch_assoc($r_pendientes)): $hay_trueques = true; ?>
        <div class="trueque-item">
          <div class="badge <?php echo $badge_estado[$tr['estado']] ?? 'badge-yellow'; ?>"><?php echo ucfirst($tr['estado']); ?></div>
          <div class="trueque-exchange">
            <span class="t-item"><?php echo $iconos_cat[$tr['cat_propone']] ?? '📦'; ?> <?php echo htmlspecialchars($tr['oferta_propone']); ?></span>
            <span class="t-arrow">⇄</span>
            <span class="t-item"><?php echo $iconos_cat[$tr['cat_recibe']] ?? '📦'; ?> <?php echo htmlspecialchars($tr['oferta_recibe']); ?></span>
          </div>
          <div class="trueque-info">
            <div class="badge <?php echo $badge_estado[$tr['estado']] ?? 'badge-yellow'; ?>"><?php echo ucfirst($tr['estado']); ?></div>
            <div class="trueque-user">Con: <?php echo htmlspecialchars($tr['nombre_otro_usuario']); ?></div>
          </div>
          <?php if ($tr['estado'] === 'pendiente' && intval($tr['id_usuario_recibe']) === intval($usuario_id)): ?>
          <!-- Solo quien RECIBE la propuesta puede aceptarla o rechazarla -->
          <div style="display:flex; gap:6px;">
            <button class="btn btn-primary btn-sm" onclick="cambiarEstadoTrueque(<?php echo intval($tr['id_trueque']); ?>, 'aceptado', this)">Aceptar</button>
            <button class="btn btn-secondary btn-sm" onclick="cambiarEstadoTrueque(<?php echo intval($tr['id_trueque']); ?>, 'cancelado', this)">Rechazar</button>
          </div>
          <?php elseif ($tr['estado'] === 'pendiente'): ?>
          <!-- Quien PROPUSO solo espera, o cancela su propuesta -->
          <div style="display:flex; gap:6px; align-items:center;">
            <span class="trueque-user">⏳ Esperando respuesta</span>
            <button class="btn btn-ghost btn-sm" onclick="cambiarEstadoTrueque(<?php echo intval($tr['id_trueque']); ?>, 'cancelado', this)">Cancelar</button>
          </div>
          <?php else: ?>
          <button class="btn btn-ghost btn-sm" onclick="showSection('chat')">Chat</button>
          <?php endif; ?>
        </div>
          <?php endwhile; ?>
        <?php endif; ?>
        <?php if (!$hay_trueques): ?>
        <div class="trueque-item" style="text-align:center; color:var(--gris-medio); padding:24px;">
          Todavía no tienes trueques. ¡Explora ofertas y proponé el primero!
        </div>
        <?php endif; ?>

        <!-- OFERTAS RECIENTES -->
        <div class="flex justify-between items-center mt-lg mb-md">
          <h3 style="font-family:var(--font-display); font-size:18px; letter-spacing:1px;">OFERTAS RECIENTES</h3>
          <button class="btn btn-ghost btn-sm" onclick="showSection('ofertas')">Ver todas</button>
        </div>
        <div class="oferta-grid">
          <div class="oc"><div class="oc-img">📦<span class="badge badge-red" style="position:absolute;top:10px;left:10px;">Producto</span></div><div class="oc-body"><div class="oc-title">Bicicleta montañera rodado 26</div><div class="oc-meta"><div class="avatar avatar-sm">C</div>Carlos M. · Bogotá</div></div><div class="oc-footer"><button class="btn btn-primary btn-sm btn-full" onclick="showToast('🤝 Propuesta enviada a Carlos')">Proponer trueque</button></div></div>
          <div class="oc"><div class="oc-img">🎸<span class="badge badge-blue" style="position:absolute;top:10px;left:10px;">Servicio</span></div><div class="oc-body"><div class="oc-title">Clases de guitarra (10 sesiones)</div><div class="oc-meta"><div class="avatar avatar-sm" style="background:#2980b9">A</div>Ana P. · Medellín</div></div><div class="oc-footer"><button class="btn btn-primary btn-sm btn-full" onclick="showToast('🤝 Propuesta enviada a Ana')">Proponer trueque</button></div></div>
          <div class="oc"><div class="oc-img">🍳<span class="badge badge-yellow" style="position:absolute;top:10px;left:10px;">Experiencia</span></div><div class="oc-body"><div class="oc-title">Clases de cocina italiana</div><div class="oc-meta"><div class="avatar avatar-sm" style="background:#8e44ad">M</div>María G. · Bogotá</div></div><div class="oc-footer"><button class="btn btn-primary btn-sm btn-full" onclick="showToast('🤝 Propuesta enviada a María')">Proponer trueque</button></div></div>
        </div>
      </div>
    </div>

    <!-- ===== SECCIÓN: OFERTAS ===== -->
    <div id="sec-ofertas" style="display:none;">
      <div class="page-header">
        <div class="page-title">EXPLORAR OFERTAS</div>
        <button class="btn btn-primary" onclick="showModal('modalOferta')"><i class="fa fa-plus"></i> Publicar oferta</button>
      </div>
      <div class="page-body">
        <div class="search-bar mb-lg" style="max-width:100%;">
          <span class="search-icon"><i class="fa fa-search"></i></span>
          <input type="text" placeholder="Buscar por nombre, ciudad o categoría..." id="searchDash" oninput="filterDash()">
        </div>
        <div style="display:flex; gap:8px; margin-bottom:20px; flex-wrap:wrap;">
          <button class="btn btn-ghost btn-sm filter-cat active" onclick="setFilter(this,'')">Todas</button>
          <button class="btn btn-ghost btn-sm filter-cat" onclick="setFilter(this,'producto')">📦 Productos</button>
          <button class="btn btn-ghost btn-sm filter-cat" onclick="setFilter(this,'servicio')">🛠️ Servicios</button>
          <button class="btn btn-ghost btn-sm filter-cat" onclick="setFilter(this,'conocimiento')">📚 Conocimiento</button>
          <button class="btn btn-ghost btn-sm filter-cat" onclick="setFilter(this,'experiencia')">🎭 Experiencias</button>
        </div>
        <div class="oferta-grid" id="dashOfertaGrid"></div>
      </div>
    </div>

    <!-- ===== SECCIÓN: MIS OFERTAS ===== -->
    <!--
      Esta sección antes tenía datos falsos (hardcodeados).
      Ahora carga las ofertas REALES del usuario desde la BD
      usando fetch() que es como mandarle un mensajito a PHP
      y esperar la respuesta sin recargar la página.
    -->
    <div id="sec-mis-ofertas" style="display:none;">
      <div class="page-header">
        <div>
          <div class="page-title">MIS OFERTAS</div>
          <!--
            Este span se actualiza automáticamente
            con el total real de ofertas del usuario
          -->
          <div style="font-size:13px; color:var(--gris-medio);">
            Total: <span id="misOfertasTotal">...</span> publicadas
          </div>
        </div>
        <button class="btn btn-primary" onclick="showModal('modalOferta')">
          <i class="fa fa-plus"></i> Nueva oferta
        </button>
      </div>

      <div class="page-body">

        <!--
          TABS = pestañas para filtrar por estado
          Cada botón llama a filtrarMisOfertas() con el estado
          'todos', 'activa', 'intercambiada', 'inactiva'
        -->
        <div class="tabs-bar">
          <button class="tab-btn active"
                  onclick="filtrarMisOfertas(this, 'todos')">
            Todas
          </button>
          <button class="tab-btn"
                  onclick="filtrarMisOfertas(this, 'activa')">
            Activas
          </button>
          <button class="tab-btn"
                  onclick="filtrarMisOfertas(this, 'intercambiada')">
            Intercambiadas
          </button>
          <button class="tab-btn"
                  onclick="filtrarMisOfertas(this, 'inactiva')">
            Inactivas
          </button>
        </div>

        <!--
          Este div es el CONTENEDOR donde PHP va a poner
          las tarjetas de ofertas reales.
          Empieza con un mensaje de "cargando..."
          que desaparece cuando llegan los datos.
          Es como el letrero de "un momento por favor"
          de una tienda mientras te atienden.
        -->
        <div id="misOfertasGrid" class="oferta-grid">
          <div style="color:var(--gris-medio); font-size:14px; padding:20px;">
            <i class="fa fa-spinner fa-spin"></i> Cargando tus ofertas...
          </div>
        </div>

      </div>
    </div>

    <!-- ===== SECCIÓN: TRUEQUES ===== -->
    <div id="sec-trueques" style="display:none;">
      <div class="page-header"><div class="page-title">MIS TRUEQUES</div></div>
      <div class="page-body">
        <div class="tabs-bar">
          <button class="tab-btn active" onclick="filterTrueques(this,'todos')">Todos (<?php echo count($todos_trueques); ?>)</button>
          <button class="tab-btn" onclick="filterTrueques(this,'pendiente')">Pendientes (<?php echo $conteo_estado['pendiente']; ?>)</button>
          <button class="tab-btn" onclick="filterTrueques(this,'aceptado')">Aceptados (<?php echo $conteo_estado['aceptado']; ?>)</button>
          <button class="tab-btn" onclick="filterTrueques(this,'completado')">Completados (<?php echo $conteo_estado['completado']; ?>)</button>
        </div>
        <div id="truequesContainer">
          <?php if (count($todos_trueques) === 0): ?>
          <div class="trueque-item" style="text-align:center; color:var(--gris-medio); padding:24px;">
            Todavía no tienes trueques. ¡Explora ofertas y proponé el primero!
          </div>
          <?php endif; ?>
          <?php foreach ($todos_trueques as $tt): ?>
          <div class="trueque-item" data-estado="<?php echo $tt['estado']; ?>">
            <div class="trueque-exchange">
              <span class="t-item"><?php echo $iconos_cat[$tt['cat_propone']] ?? '📦'; ?> <?php echo htmlspecialchars($tt['oferta_propone']); ?></span>
              <span class="t-arrow">⇄</span>
              <span class="t-item"><?php echo $iconos_cat[$tt['cat_recibe']] ?? '📦'; ?> <?php echo htmlspecialchars($tt['oferta_recibe']); ?></span>
            </div>
            <div class="trueque-info">
              <div class="badge <?php echo $badge_estado[$tt['estado']] ?? 'badge-yellow'; ?>"><?php echo ucfirst($tt['estado']); ?></div>
              <div class="trueque-user">Con: <?php echo htmlspecialchars($tt['nombre_otro_usuario']); ?> · <?php echo date('d M Y', strtotime($tt['fecha_propuesta'])); ?></div>
            </div>
            <?php if ($tt['estado'] === 'pendiente' && intval($tt['id_usuario_recibe']) === intval($usuario_id)): ?>
            <!-- Solo quien RECIBE la propuesta puede aceptarla o rechazarla -->
            <div style="display:flex;gap:6px;">
              <button class="btn btn-primary btn-sm" onclick="cambiarEstadoTrueque(<?php echo intval($tt['id_trueque']); ?>, 'aceptado', this)">Aceptar</button>
              <button class="btn btn-secondary btn-sm" onclick="cambiarEstadoTrueque(<?php echo intval($tt['id_trueque']); ?>, 'cancelado', this)">Rechazar</button>
            </div>
            <?php elseif ($tt['estado'] === 'pendiente'): ?>
            <div style="display:flex;gap:6px;align-items:center;">
              <span class="trueque-user">⏳ Esperando respuesta</span>
              <button class="btn btn-ghost btn-sm" onclick="cambiarEstadoTrueque(<?php echo intval($tt['id_trueque']); ?>, 'cancelado', this)">Cancelar</button>
            </div>
            <?php elseif ($tt['estado'] === 'completado' && $tt['mi_evaluacion'] === null): ?>
            <button class="btn btn-primary btn-sm"
                    data-id="<?php echo intval($tt['id_trueque']); ?>"
                    data-nombre="<?php echo htmlspecialchars($tt['nombre_otro_usuario']); ?>"
                    onclick="abrirEvaluar(this)">Evaluar</button>
            <?php elseif ($tt['estado'] === 'completado' && $tt['mi_evaluacion'] !== null): ?>
            <div class="badge badge-green">⭐ <?php echo $tt['mi_evaluacion']; ?>/5 evaluado</div>
            <?php elseif ($tt['estado'] === 'aceptado'): ?>
            <div style="display:flex;gap:6px;">
              <button class="btn btn-primary btn-sm" onclick="cambiarEstadoTrueque(<?php echo intval($tt['id_trueque']); ?>, 'completado', this)">Completar</button>
              <button class="btn btn-ghost btn-sm" onclick="showSection('chat')">💬 Chat</button>
            </div>
            <?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- ===== SECCIÓN: CHAT ===== -->
    <div id="sec-chat" style="display:none;">
      <div class="page-header"><div class="page-title">MENSAJES</div></div>
      <div class="page-body">
        <div class="flex gap-lg chat-layout" id="chatLayout">
          <!-- Lista chats -->
          <div class="chat-list">
            <div class="chat-list-item" onclick="openChat('María García','M','#C0392B')">
              <div class="avatar avatar-md">M</div>
              <div style="flex:1; min-width:0;">
                <div style="font-weight:700; font-size:14px;">María García</div>
                <div class="chat-preview">¿Aún tienes la guitarra?</div>
              </div>
              <div style="display:flex;flex-direction:column;align-items:flex-end;gap:4px;">
                <span class="chat-hora">10:32</span>
                <span class="badge-count">2</span>
              </div>
            </div>
            <div class="chat-list-item" onclick="openChat('Pedro López','P','#2980b9')">
              <div class="avatar avatar-md" style="background:#2980b9">P</div>
              <div style="flex:1; min-width:0;">
                <div style="font-weight:700; font-size:14px;">Pedro López</div>
                <div class="chat-preview">Perfecto, acepto el trueque 🤝</div>
              </div>
              <div><span class="chat-hora">Ayer</span></div>
            </div>
            <div class="chat-list-item" onclick="openChat('Laura Vargas','L','#27ae60')">
              <div class="avatar avatar-md" style="background:#27ae60">L</div>
              <div style="flex:1; min-width:0;">
                <div style="font-weight:700; font-size:14px;">Laura Vargas</div>
                <div class="chat-preview">Gracias por la reparación 😊</div>
              </div>
              <div><span class="chat-hora">Lun</span></div>
            </div>
            <div class="chat-list-item" onclick="openChat('Ana Pérez','A','#8e44ad')">
              <div class="avatar avatar-md" style="background:#8e44ad">A</div>
              <div style="flex:1; min-width:0;">
                <div style="font-weight:700; font-size:14px;">Ana Pérez</div>
                <div class="chat-preview">¿Podemos acordar la fecha?</div>
              </div>
              <div style="display:flex;flex-direction:column;align-items:flex-end;gap:4px;">
                <span class="chat-hora">Dom</span>
                <span class="badge-count">1</span>
              </div>
            </div>
          </div>
          <!-- Ventana chat -->
          <div class="chat-window">
            <div class="chat-window-header">
              <button class="btn btn-ghost btn-sm chat-volver" onclick="volverListaChat()" aria-label="Volver a la lista"><i class="fa fa-arrow-left"></i></button>
              <div class="avatar avatar-sm" id="chatAvatar">M</div>
              <div style="font-weight:700; font-size:14px;" id="chatName">María García</div>
              <div style="margin-left:auto; display:flex; gap:8px;">
                <button class="btn btn-ghost btn-sm" onclick="showToast('📞 Llamando...')"><i class="fa fa-phone"></i></button>
                <button class="btn btn-ghost btn-sm" onclick="showToast('🔄 Ver trueque relacionado')"><i class="fa fa-exchange-alt"></i></button>
              </div>
            </div>
            <div class="chat-messages" id="chatMessages">
              <div class="msg msg-in">Hola! Vi tu oferta de la guitarra, me interesa 🎸</div>
              <div class="msg msg-out">¡Hola María! Sí, está disponible. ¿Qué tienes para intercambiar?</div>
              <div class="msg msg-in">Tengo una laptop i5 8va generación, 8GB RAM, SSD 256GB. ¿Te interesa?</div>
              <div class="msg msg-out">Suena bien! ¿Puedes enviarme fotos de la laptop?</div>
              <div class="msg msg-in">¿Aún tienes la guitarra disponible? 😊</div>
            </div>
            <div class="chat-input-bar">
              <input type="text" id="chatInput" placeholder="Escribe un mensaje..." onkeydown="if(event.key==='Enter') sendMsg()">
              <button class="btn btn-primary btn-sm" onclick="sendMsg()"><i class="fa fa-paper-plane"></i></button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ===== SECCIÓN: PERFIL ===== -->
    <div id="sec-perfil" style="display:none;">
      <div class="page-header"><div class="page-title">MI PERFIL</div><button class="btn btn-secondary" onclick="abrirModalEditarPerfil()"><i class="fa fa-edit"></i> Editar perfil</button></div>
      <div class="page-body">
        <div class="profile-header-box">
                    <div class="avatar avatar-xl" style="margin:0 auto 16px;"><?php echo strtoupper(substr($usuario_nombre, 0, 1)); ?></div>
          <div style="font-family:var(--font-display); font-size:26px; letter-spacing:1px;" id="profileName"><?php echo strtoupper($usuario_nombre); ?></div>
          <div style="color:var(--gris-medio); font-size:14px; margin-top:4px;" id="profileEmail"><?php echo $_SESSION['usuario_correo']; ?></div>
          <div style="color:var(--gris-medio); font-size:13px; margin-top:4px;"><i class="fa fa-map-marker-alt"></i> <?php echo $_SESSION['usuario_ciudad']; ?></div>
          <div class="profile-stats">
            <div><div class="profile-stat-num"><?php echo $total_trueques; ?></div><div class="profile-stat-label">Trueques</div></div>
            <div><div class="profile-stat-num"><?php echo $total_ofertas; ?></div><div class="profile-stat-label">Ofertas</div></div>
            <div><div class="profile-stat-num"><?php echo $reputacion; ?>⭐</div><div class="profile-stat-label">Reputación</div></div>
            <div><div class="profile-stat-num"><?php echo $total_favs; ?></div><div class="profile-stat-label">Favoritos</div></div>
          </div>
        </div>
        <div style="max-width:560px; margin:0 auto;">
          <div class="menu-item-profile" onclick="showSection('mis-ofertas')"><span style="font-size:18px;">📦</span><span>Mis ofertas publicadas</span><i class="fa fa-chevron-right arrow"></i></div>
          <div class="menu-item-profile" onclick="showToast('❤️ Abriendo favoritos...')"><span style="font-size:18px;">❤️</span><span>Favoritos guardados</span><i class="fa fa-chevron-right arrow"></i></div>
          <div class="menu-item-profile" onclick="showSection('notificaciones')"><span style="font-size:18px;">🔔</span><span>Notificaciones</span><i class="fa fa-chevron-right arrow"></i></div>
          <div class="menu-item-profile" onclick="showToast('🔒 Abriendo seguridad...')"><span style="font-size:18px;">🔒</span><span>Privacidad y seguridad</span><i class="fa fa-chevron-right arrow"></i></div>
          <div class="menu-item-profile" onclick="showToast('🛡️ Ley 1581/2012 - Protección de datos')"><span style="font-size:18px;">🛡️</span><span>Protección de datos (Ley 1581/2012)</span><i class="fa fa-chevron-right arrow"></i></div>
          <div class="menu-item-profile" onclick="showToast('⭐ Abriendo calificaciones...')"><span style="font-size:18px;">⭐</span><span>Mis calificaciones</span><i class="fa fa-chevron-right arrow"></i></div>
          <div class="menu-item-profile" onclick="logout()" style="border-color:var(--rojo-border);"><span style="font-size:18px;">🚪</span><span style="color:var(--rojo-tm);">Cerrar sesión</span><i class="fa fa-chevron-right arrow"></i></div>
        </div>
      </div>
    </div>

    <!-- ===== SECCIÓN: NOTIFICACIONES ===== -->
    <div id="sec-notificaciones" style="display:none;">
      <div class="page-header"><div class="page-title">NOTIFICACIONES</div><button class="btn btn-ghost btn-sm" onclick="showToast('✅ Todas marcadas como leídas')">Marcar todas leídas</button></div>
      <div class="page-body">
        <div style="display:flex; flex-direction:column; gap:10px; max-width:700px;">
          <div class="card" style="border-left:3px solid var(--rojo-tm);">
            <div style="display:flex; gap:12px; align-items:flex-start;">
              <span style="font-size:24px;">🤝</span>
              <div><strong style="font-size:14px;">Nueva propuesta de trueque</strong><br><span style="color:var(--gris-medio); font-size:13px;">María García quiere intercambiar su Laptop i5 por tu Guitarra acústica.</span><br><span style="font-size:11px; color:var(--gris-medio);">Hace 2 horas</span></div>
            </div>
          </div>
          <div class="card" style="border-left:3px solid var(--verde);">
            <div style="display:flex; gap:12px; align-items:flex-start;">
              <span style="font-size:24px;">✅</span>
              <div><strong style="font-size:14px;">Trueque completado</strong><br><span style="color:var(--gris-medio); font-size:13px;">Tu trueque con Laura Vargas fue completado exitosamente.</span><br><span style="font-size:11px; color:var(--gris-medio);">Hace 1 día</span></div>
            </div>
          </div>
          <div class="card" style="border-left:3px solid var(--azul);">
            <div style="display:flex; gap:12px; align-items:flex-start;">
              <span style="font-size:24px;">💬</span>
              <div><strong style="font-size:14px;">Nuevo mensaje de Pedro López</strong><br><span style="color:var(--gris-medio); font-size:13px;">"Perfecto, acepto el trueque 🤝"</span><br><span style="font-size:11px; color:var(--gris-medio);">Hace 2 días</span></div>
            </div>
          </div>
          <div class="card">
            <div style="display:flex; gap:12px; align-items:flex-start;">
              <span style="font-size:24px;">⭐</span>
              <div><strong style="font-size:14px;">Nueva evaluación recibida</strong><br><span style="color:var(--gris-medio); font-size:13px;">Laura Vargas te dio 5 estrellas: "Excelente reparación, muy profesional"</span><br><span style="font-size:11px; color:var(--gris-medio);">Hace 3 días</span></div>
            </div>
          </div>
          <div class="card">
            <div style="display:flex; gap:12px; align-items:flex-start;">
              <span style="font-size:24px;">🎉</span>
              <div><strong style="font-size:14px;">¡Bienvenido a Trueque Match!</strong><br><span style="color:var(--gris-medio); font-size:13px;">Tu cuenta fue creada exitosamente. ¡Publica tu primera oferta!</span><br><span style="font-size:11px; color:var(--gris-medio);">Hace 5 días</span></div>
            </div>
          </div>
        </div>
      </div>
    </div>

  </main>
</div>

<!-- MODAL NUEVA OFERTA -->
<div class="modal-overlay" id="modalOferta" onclick="if(event.target===this)closeModal('modalOferta')">
  <div class="modal" style="max-width:560px;">
    <div class="modal-title">PUBLICAR NUEVA OFERTA</div>
    <form id="formNuevaOferta"
      style="display:flex; flex-direction:column; gap:16px;"
      onsubmit="submitOferta(event)">

  <div class="form-group">
    <label class="form-label">Título de la oferta</label>
    <input type="text"
           id="oferta_titulo"
           name="titulo"
           class="form-control"
           placeholder="¿Qué ofreces?"
           required
           maxlength="200">
  </div>

  <div class="form-group">
    <label class="form-label">Descripción</label>
    <textarea id="oferta_descripcion"
              name="descripcion"
              class="form-control"
              placeholder="Describe tu oferta con detalle..."
              required></textarea>
  </div>

  <div class="form-group">
    <label class="form-label">Categoría</label>
    <input type="hidden"
           id="oferta_categoria"
           name="categoria"
           value="producto">
    <div class="cat-selector">
      <div class="cat-option selected" onclick="selectCat(this,'producto')">📦 Producto</div>
      <div class="cat-option" onclick="selectCat(this,'servicio')">🛠️ Servicio</div>
      <div class="cat-option" onclick="selectCat(this,'conocimiento')">📚 Conocimiento</div>
      <div class="cat-option" onclick="selectCat(this,'experiencia')">🎭 Experiencia</div>
    </div>
  </div>

  <div class="form-cols">
    <div class="form-group">
      <label class="form-label">Ciudad</label>
      <select id="oferta_ciudad"
              name="ciudad"
              class="form-control">
        <option value="Bogotá">Bogotá</option>
        <option value="Medellín">Medellín</option>
        <option value="Cali">Cali</option>
        <option value="Barranquilla">Barranquilla</option>
        <option value="Cartagena">Cartagena</option>
      </select>
    </div>
    <div class="form-group">
      <label class="form-label">Valor estimado (COP)</label>
      <input type="number"
             id="oferta_valor"
             name="valor_estimado"
             class="form-control"
             placeholder="Opcional"
             min="0"
             step="1000">
    </div>
  </div>

  <div style="display:flex; gap:10px; margin-top:8px;">
    <button type="button"
            class="btn btn-ghost btn-full"
            onclick="closeModal('modalOferta')">
      Cancelar
    </button>
    <button type="submit"
            id="btnPublicar"
            class="btn btn-primary btn-full">
      PUBLICAR OFERTA
    </button>
  </div>
  
</form>
  </div>
</div>
<!-- MODAL EDITAR OFERTA -->
<div class="modal-overlay" id="modalEditarOferta" onclick="if(event.target===this)closeModal('modalEditarOferta')">
  <div class="modal" style="max-width:560px;">
    <div class="modal-title">EDITAR OFERTA</div>
    <form id="formEditarOferta"
      style="display:flex; flex-direction:column; gap:16px;"
      onsubmit="guardarEdicionOferta(event)">

  <input type="hidden" id="edit_id_oferta" name="id_oferta">

  <div class="form-group">
    <label class="form-label">Título de la oferta</label>
    <input type="text"
           id="edit_titulo"
           name="titulo"
           class="form-control"
           placeholder="¿Qué ofreces?"
           required
           maxlength="200">
  </div>

  <div class="form-group">
    <label class="form-label">Descripción</label>
    <textarea id="edit_descripcion"
              name="descripcion"
              class="form-control"
              placeholder="Describe tu oferta con detalle..."
              required></textarea>
  </div>

  <div class="form-group">
    <label class="form-label">Categoría</label>
    <input type="hidden"
           id="edit_categoria"
           name="categoria"
           value="producto">
    <div class="cat-selector">
      <div class="cat-option" data-cat="producto" onclick="selectCatEditar(this,'producto')">📦 Producto</div>
      <div class="cat-option" data-cat="servicio" onclick="selectCatEditar(this,'servicio')">🛠️ Servicio</div>
      <div class="cat-option" data-cat="conocimiento" onclick="selectCatEditar(this,'conocimiento')">📚 Conocimiento</div>
      <div class="cat-option" data-cat="experiencia" onclick="selectCatEditar(this,'experiencia')">🎭 Experiencia</div>
    </div>
  </div>

  <div class="form-cols">
    <div class="form-group">
      <label class="form-label">Ciudad</label>
      <select id="edit_ciudad"
              name="ciudad"
              class="form-control">
        <option value="Bogotá">Bogotá</option>
        <option value="Medellín">Medellín</option>
        <option value="Cali">Cali</option>
        <option value="Barranquilla">Barranquilla</option>
        <option value="Cartagena">Cartagena</option>
      </select>
    </div>
    <div class="form-group">
      <label class="form-label">Valor estimado (COP)</label>
      <input type="number"
             id="edit_valor"
             name="valor_estimado"
             class="form-control"
             placeholder="Opcional"
             min="0"
             step="1000">
    </div>
  </div>

  <div style="display:flex; gap:10px; margin-top:8px;">
    <button type="button"
            class="btn btn-ghost btn-full"
            onclick="closeModal('modalEditarOferta')">
      Cancelar
    </button>
    <button type="submit"
            id="btnGuardarEdicion"
            class="btn btn-primary btn-full">
      GUARDAR CAMBIOS
    </button>
  </div>

</form>
  </div>
</div>
<!-- MODAL EDITAR PERFIL -->
<div class="modal-overlay" id="modalEditarPerfil" onclick="if(event.target===this)closeModal('modalEditarPerfil')">
  <div class="modal" style="max-width:480px;">
    <div class="modal-title">EDITAR PERFIL</div>
    <form id="formEditarPerfil"
      style="display:flex; flex-direction:column; gap:16px;"
      onsubmit="guardarEdicionPerfil(event)">

  <div class="form-group">
    <label class="form-label">Nombre completo</label>
    <input type="text"
           id="perfil_nombre"
           name="nombre"
           class="form-control"
           value="<?php echo htmlspecialchars($usuario_nombre); ?>"
           required
           maxlength="100">
  </div>

  <div class="form-group">
    <label class="form-label">Teléfono</label>
    <input type="text"
           id="perfil_telefono"
           name="telefono"
           class="form-control"
           value="<?php echo htmlspecialchars($usuario_telefono); ?>"
           placeholder="Opcional"
           maxlength="15">
  </div>

  <div class="form-group">
    <label class="form-label">Ciudad</label>
    <select id="perfil_ciudad" name="ciudad" class="form-control">
      <?php
        $ciudades = ['Bogotá','Medellín','Cali','Barranquilla','Cartagena'];
        $ciudad_actual = $_SESSION['usuario_ciudad'] ?? '';
        foreach ($ciudades as $c) {
            $sel = ($c === $ciudad_actual) ? 'selected' : '';
            echo "<option value=\"$c\" $sel>$c</option>";
        }
      ?>
    </select>
  </div>

  <div style="color:var(--gris-medio); font-size:12px;">
    El correo no se puede editar aquí porque también se usa para iniciar sesión.
  </div>

  <div style="display:flex; gap:10px; margin-top:8px;">
    <button type="button"
            class="btn btn-ghost btn-full"
            onclick="closeModal('modalEditarPerfil')">
      Cancelar
    </button>
    <button type="submit"
            id="btnGuardarPerfil"
            class="btn btn-primary btn-full">
      GUARDAR CAMBIOS
    </button>
  </div>

</form>
  </div>
</div>
<!-- ===== MODAL: EVALUAR TRUEQUE ===== -->
<div class="modal-overlay" id="modalEvaluar" onclick="if(event.target===this)closeModal('modalEvaluar')">
  <div class="modal" style="max-width:420px;">
    <div class="modal-title">EVALUAR TRUEQUE</div>
    <form onsubmit="enviarEvaluacion(event)" style="display:flex; flex-direction:column; gap:16px;">
      <div style="color:var(--gris-medio); font-size:14px;">¿Cómo te fue con <strong id="evalNombre" style="color:var(--blanco-calido);"></strong>?</div>
      <!-- 5 estrellas: al tocar una se pintan las estrellas hasta esa posición -->
      <div id="evalEstrellas" style="display:flex; justify-content:center; gap:4px;">
        <button type="button" class="star-btn" data-v="1" onclick="elegirEstrellas(1)" aria-label="1 estrella">★</button>
        <button type="button" class="star-btn" data-v="2" onclick="elegirEstrellas(2)" aria-label="2 estrellas">★</button>
        <button type="button" class="star-btn" data-v="3" onclick="elegirEstrellas(3)" aria-label="3 estrellas">★</button>
        <button type="button" class="star-btn" data-v="4" onclick="elegirEstrellas(4)" aria-label="4 estrellas">★</button>
        <button type="button" class="star-btn" data-v="5" onclick="elegirEstrellas(5)" aria-label="5 estrellas">★</button>
      </div>
      <div class="form-group">
        <label class="form-label">Comentario (opcional)</label>
        <textarea id="evalComentario" class="form-control" maxlength="200" placeholder="Cuéntanos cómo fue el intercambio"></textarea>
      </div>
      <div style="display:flex; gap:10px;">
        <button type="button" class="btn btn-ghost btn-full" onclick="closeModal('modalEvaluar')">Cancelar</button>
        <button type="submit" id="btnEnviarEval" class="btn btn-primary btn-full">ENVIAR</button>
      </div>
    </form>
  </div>
</div>
 <!-- TOAST CONTAINER -->
<div class="toast-container" id="toastContainer"></div>

<script>
// --- INIT ---
window.onload = function() {
  const user = sessionStorage.getItem('tm_user') || 'Gerson';
  const name = user.charAt(0).toUpperCase() + user.slice(1);
  //document.getElementById('sidebarName').textContent = name;
  //document.getElementById('sidebarAvatar').textContent = name[0].toUpperCase();
  //document.getElementById('headerName').textContent = name.toUpperCase();
  //document.getElementById('profileName').textContent = name.toUpperCase() + ' LÓPEZ';
  //document.getElementById('profileEmail').textContent = user + '@correo.com';
  renderDashOfertas(allOfertas);
};

// --- SECTIONS ---
const sections = ['home','ofertas','mis-ofertas','trueques','chat','perfil','notificaciones'];
function toggleMenu() {
  document.querySelector('.sidebar-nav').classList.toggle('abierto');
  document.getElementById('menuBackdrop').classList.toggle('abierto');
}

function showSection(id) {
  // En celular: cerramos el menú deslizable al elegir una sección
  const navMovil = document.querySelector('.sidebar-nav');
  if (navMovil) navMovil.classList.remove('abierto');
  const fondoMenu = document.getElementById('menuBackdrop');
  if (fondoMenu) fondoMenu.classList.remove('abierto');

  // Ocultamos todas las secciones primero
  sections.forEach(s => {
    document.getElementById('sec-'+s).style.display = 'none';
  });
  // Mostramos solo la sección pedida
  document.getElementById('sec-'+id).style.display = 'block';

  // Actualizamos qué item del menú lateral está activo
  document.querySelectorAll('.menu-item').forEach(m => m.classList.remove('active'));
  document.querySelectorAll('.menu-item').forEach(m => {
    if (m.getAttribute('onclick') && m.getAttribute('onclick').includes("'"+id+"'"))
      m.classList.add('active');
  });

  /*
   * NUEVO: Si el usuario abre "Mis Ofertas"
   * cargamos las ofertas reales de la BD automáticamente.
   * Es como encender la tele cuando entras a la sala —
   * no tienes que hacer nada extra, solo entrar.
   */
  if (id === 'mis-ofertas') {
    cargarMisOfertas();
  }
}

// --- OFERTAS ---
const allOfertas = [
  { icon:'📦', titulo:'Bicicleta montañera rodado 26', cat:'producto', ciudad:'Bogotá', user:'Carlos M.', av:'C', avC:'#C0392B' },
  { icon:'🎸', titulo:'Clases de guitarra (10 sesiones)', cat:'servicio', ciudad:'Medellín', user:'Ana P.', av:'A', avC:'#2980b9' },
  { icon:'💻', titulo:'Curso Python completo', cat:'conocimiento', ciudad:'Cali', user:'Luis R.', av:'L', avC:'#27ae60' },
  { icon:'🍳', titulo:'Clases de cocina italiana', cat:'experiencia', ciudad:'Bogotá', user:'María G.', av:'M', avC:'#8e44ad' },
  { icon:'🔧', titulo:'Reparación de computadores', cat:'servicio', ciudad:'Barranquilla', user:'Pedro L.', av:'P', avC:'#e67e22' },
  { icon:'📱', titulo:'iPhone 11 seminuevo', cat:'producto', ciudad:'Medellín', user:'Sandra V.', av:'S', avC:'#C0392B' },
];
const catBadge = { producto:'badge-red', servicio:'badge-blue', conocimiento:'badge-green', experiencia:'badge-yellow' };
const catLabel = { producto:'Producto', servicio:'Servicio', conocimiento:'Conocimiento', experiencia:'Experiencia' };
let currentFilter = '';

function renderDashOfertas(list) {
  const g = document.getElementById('dashOfertaGrid');
  if (!g) return;
  g.innerHTML = list.map(o => `
    <div class="oc">
      <div class="oc-img">${o.icon}<span class="badge ${catBadge[o.cat]}" style="position:absolute;top:10px;left:10px;">${catLabel[o.cat]}</span></div>
      <div class="oc-body">
        <div class="oc-title">${o.titulo}</div>
        <div class="oc-meta"><div class="avatar avatar-sm" style="background:${o.avC}">${o.av}</div>${o.user} · ${o.ciudad}</div>
      </div>
      <div class="oc-footer">
        <button class="btn btn-primary btn-sm btn-full" onclick="showToast('🤝 Propuesta enviada a ${o.user}')">Proponer trueque</button>
        <button class="btn btn-ghost btn-sm btn-icon" onclick="showToast('❤️ Guardado en favoritos')"><i class="fa fa-heart"></i></button>
      </div>
    </div>`).join('');
}

function setFilter(el, cat) {
  document.querySelectorAll('.filter-cat').forEach(b => b.classList.remove('active'));
  el.classList.add('active');
  currentFilter = cat;
  filterDash();
}
function filterDash() {
  const q = (document.getElementById('searchDash')||{value:''}).value.toLowerCase();
  let list = allOfertas;
  if (currentFilter) list = list.filter(o => o.cat === currentFilter);
  if (q) list = list.filter(o => o.titulo.toLowerCase().includes(q) || o.ciudad.toLowerCase().includes(q));
  renderDashOfertas(list);
}

// --- TRUEQUES FILTER ---
function filterTrueques(el, estado) {
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  el.classList.add('active');
  document.querySelectorAll('#truequesContainer .trueque-item').forEach(item => {
    item.style.display = (estado === 'todos' || item.dataset.estado === estado) ? 'flex' : 'none';
  });
}

// --- CHAT ---
// Cada contacto tiene su propia conversación (maqueta: vive en memoria mientras la página esté abierta)
const conversaciones = {
  'María García': [
    ['in','Hola! Vi tu oferta de la guitarra, me interesa 🎸'],
    ['out','¡Hola María! Sí, está disponible. ¿Qué tienes para intercambiar?'],
    ['in','Tengo una laptop i5 8va generación, 8GB RAM, SSD 256GB. ¿Te interesa?'],
    ['out','Suena bien! ¿Puedes enviarme fotos de la laptop?'],
    ['in','¿Aún tienes la guitarra disponible? 😊']
  ],
  'Pedro López': [
    ['out','Hola Pedro, te propongo cambiar mi bicicleta por tu consola.'],
    ['in','Me parece bien, ¿en qué estado está la bicicleta?'],
    ['out','Está en buen estado, casi nueva.'],
    ['in','Perfecto, acepto el trueque 🤝']
  ],
  'Laura Vargas': [
    ['in','Hola, quedó lista la reparación de tu computador.'],
    ['out','¡Qué bien! Muchas gracias por la ayuda.'],
    ['in','Con gusto. Cuando quieras te paso a recoger lo del intercambio.'],
    ['out','Gracias por la reparación 😊']
  ],
  'Ana Pérez': [
    ['in','Hola! Me interesa tu clase de inglés a cambio de una sesión de fotos.'],
    ['out','Claro, me parece un buen trueque.'],
    ['in','¿Podemos acordar la fecha?']
  ]
};
let chatActual = 'María García';   // contacto que se está viendo ahora

// Dibuja en pantalla los mensajes del contacto actual (textContent evita meter HTML sin querer)
function pintarChat() {
  const msgs = document.getElementById('chatMessages');
  msgs.innerHTML = '';
  (conversaciones[chatActual] || []).forEach(function (m) {
    const div = document.createElement('div');
    div.className = 'msg msg-' + m[0];
    div.textContent = m[1];
    msgs.appendChild(div);
  });
  msgs.scrollTop = msgs.scrollHeight;
}

function openChat(name, initial, color) {
  chatActual = name;   // recordar con quién hablamos
  document.getElementById('chatName').textContent = name;
  document.getElementById('chatAvatar').textContent = initial;
  document.getElementById('chatAvatar').style.background = color;
  pintarChat();   // mostrar SU conversación, no la de otro contacto
  // En celular: oculta la lista y muestra la conversación (en PC no cambia nada)
  document.getElementById('chatLayout').classList.add('chat-abierto');
}
function volverListaChat() {
  // Quita la clase para que vuelva a verse la lista de chats
  document.getElementById('chatLayout').classList.remove('chat-abierto');
}
function sendMsg() {
  const input = document.getElementById('chatInput');
  const text = input.value.trim();
  if (!text) return;
  const contacto = chatActual;   // guardar a quién se lo escribimos (por si cambia de chat antes de la respuesta)
  conversaciones[contacto].push(['out', text]);
  input.value = '';
  pintarChat();
  setTimeout(function () {
    conversaciones[contacto].push(['in', '¡Entendido! Te respondo en un momento 😊']);
    if (chatActual === contacto) pintarChat();   // solo se redibuja si sigue en ese chat
  }, 1200);
}

// --- MODAL ---
function showModal(id) { document.getElementById(id).classList.add('active'); }
function closeModal(id) { document.getElementById(id).classList.remove('active'); }
function selectCat(el, valor) {
  document.querySelectorAll('.cat-option').forEach(c => c.classList.remove('selected'));
  el.classList.add('selected');
  document.getElementById('oferta_categoria').value = valor;
}
async function submitOferta(e) {
  e.preventDefault();

  const btn = document.getElementById('btnPublicar');
  btn.disabled = true;
  btn.textContent = 'Guardando...';

  const titulo      = document.getElementById('oferta_titulo').value.trim();
  const descripcion = document.getElementById('oferta_descripcion').value.trim();
  const categoria   = document.getElementById('oferta_categoria').value;
  const ciudad      = document.getElementById('oferta_ciudad').value;
  const valor       = document.getElementById('oferta_valor').value || 0;

  const datos = new FormData();
  datos.append('titulo',         titulo);
  datos.append('descripcion',    descripcion);
  datos.append('categoria',      categoria);
  datos.append('ciudad',         ciudad);
  datos.append('valor_estimado', valor);

  try {
    const respuesta = await fetch('guardar_oferta.php', {
      method: 'POST',
      body: datos
    });
    const resultado = await respuesta.json();

    if (resultado.ok) {
      closeModal('modalOferta');
      document.getElementById('formNuevaOferta').reset();
      document.querySelectorAll('.cat-option').forEach((c, i) => {
        c.classList.toggle('selected', i === 0);
      });
      document.getElementById('oferta_categoria').value = 'producto';
      showToast('🎉 ¡Oferta #' + resultado.id + ' publicada!');
      const statCards = document.querySelectorAll('.stat-card-num');
      if (statCards[0]) {
        statCards[0].textContent = parseInt(statCards[0].textContent) + 1;
      }
    } else {
      showToast('❌ ' + resultado.mensaje);
    }

  } catch (error) {
    console.error('Error:', error);
    showToast('❌ Error de conexión. Revisa que XAMPP esté encendido.');

  } finally {
    btn.disabled = false;
    btn.textContent = 'PUBLICAR OFERTA';
  }
}

// --- TOAST ---
// --- EDITAR OFERTA ---
// Recibimos solo el id porque ya tenemos todos los datos
// guardados en memoria (todasMisOfertas) desde que cargamos
// la lista — así evitamos pasar título/descripción por el
// onclick, que se rompería con comillas o tildes
function abrirModalEditar(id) {
  const o = todasMisOfertas.find(function(x) { return x.id_oferta == id; });
  if (!o) {
    showToast('❌ No se encontró esa oferta');
    return;
  }

  document.getElementById('edit_id_oferta').value   = o.id_oferta;
  document.getElementById('edit_titulo').value      = o.titulo;
  document.getElementById('edit_descripcion').value = o.descripcion;
  document.getElementById('edit_categoria').value   = o.categoria;
  document.getElementById('edit_ciudad').value      = o.ciudad;
  document.getElementById('edit_valor').value       = o.valor_estimado;

  // Marcamos visualmente la categoría correcta en los botones
  document.querySelectorAll('#modalEditarOferta .cat-option').forEach(function(c) {
    c.classList.toggle('selected', c.getAttribute('data-cat') === o.categoria);
  });

  showModal('modalEditarOferta');
}

function selectCatEditar(el, valor) {
  el.parentElement.querySelectorAll('.cat-option').forEach(function(c) { c.classList.remove('selected'); });
  el.classList.add('selected');
  document.getElementById('edit_categoria').value = valor;
}

async function guardarEdicionOferta(e) {
  e.preventDefault();

  const btn = document.getElementById('btnGuardarEdicion');
  btn.disabled = true;
  btn.textContent = 'Guardando...';

  // api_ofertas.php lee el PUT con parse_str(), que espera el
  // cuerpo en formato "clave=valor&clave2=valor2" — por eso
  // usamos URLSearchParams y NO FormData (FormData es para POST
  // con multipart, parse_str no lo entiende)
  const cuerpo = new URLSearchParams();
  cuerpo.append('id_oferta',      document.getElementById('edit_id_oferta').value);
  cuerpo.append('titulo',         document.getElementById('edit_titulo').value.trim());
  cuerpo.append('descripcion',    document.getElementById('edit_descripcion').value.trim());
  cuerpo.append('categoria',      document.getElementById('edit_categoria').value);
  cuerpo.append('ciudad',         document.getElementById('edit_ciudad').value);
  cuerpo.append('valor_estimado', document.getElementById('edit_valor').value || 0);

  try {
    const respuesta = await fetch('api_ofertas.php', {
      method: 'PUT',
      body: cuerpo
    });
    const resultado = await respuesta.json();

    if (resultado.status === 'success') {
      closeModal('modalEditarOferta');
      showToast('✅ Oferta actualizada correctamente');
      cargarMisOfertas(); // recargamos la lista para ver el cambio reflejado
    } else {
      showToast('❌ ' + resultado.mensaje);
    }

  } catch (error) {
    console.error('Error:', error);
    showToast('❌ Error de conexión. Revisa que XAMPP esté encendido.');

  } finally {
    btn.disabled = false;
    btn.textContent = 'GUARDAR CAMBIOS';
  }
}
// --- EDITAR PERFIL ---
function abrirModalEditarPerfil() {
  showModal('modalEditarPerfil');
}

async function guardarEdicionPerfil(e) {
  e.preventDefault();

  const btn = document.getElementById('btnGuardarPerfil');
  btn.disabled = true;
  btn.textContent = 'Guardando...';

  // Igual que con las ofertas: api_usuario.php lee el PUT con
  // parse_str(), así que usamos URLSearchParams, no FormData
  const cuerpo = new URLSearchParams();
  cuerpo.append('nombre',   document.getElementById('perfil_nombre').value.trim());
  cuerpo.append('telefono', document.getElementById('perfil_telefono').value.trim());
  cuerpo.append('ciudad',   document.getElementById('perfil_ciudad').value);

  try {
    const respuesta = await fetch('api_usuario.php', {
      method: 'PUT',
      body: cuerpo
    });
    const resultado = await respuesta.json();

    if (resultado.status === 'success') {
      showToast('✅ Perfil actualizado correctamente');
      // Recargamos la página completa: el nombre y la ciudad
      // aparecen en varios lugares del dashboard (sidebar,
      // encabezado, Mi Perfil), y todos se llenan desde PHP
      // al cargar la página, así que un reload los deja
      // todos correctos de una sola vez
      setTimeout(() => location.reload(), 800);
    } else {
      showToast('❌ ' + resultado.mensaje);
      btn.disabled = false;
      btn.textContent = 'GUARDAR CAMBIOS';
    }

  } catch (error) {
    console.error('Error:', error);
    showToast('❌ Error de conexión. Revisa que XAMPP esté encendido.');
    btn.disabled = false;
    btn.textContent = 'GUARDAR CAMBIOS';
  }
}
function showToast(msg) {
  const tc = document.getElementById('toastContainer');
  const t = document.createElement('div');
  t.className = 'toast success';
  t.textContent = msg;
  tc.appendChild(t);
  setTimeout(() => t.remove(), 3500);
}
// =============================================
// MIS OFERTAS — Carga datos reales desde la BD
// =============================================
let todasMisOfertas = [];

async function cargarMisOfertas() {
  try {
    const respuesta = await fetch('mis_ofertas_ajax.php');
    const datos = await respuesta.json();
    todasMisOfertas = datos;
    document.getElementById('misOfertasTotal').textContent = datos.length;
    renderMisOfertas(todasMisOfertas);
  } catch (error) {
    console.error('Error:', error);
    document.getElementById('misOfertasGrid').innerHTML =
      '<div style="color:var(--rojo-tm); padding:20px;">❌ Error al cargar. ¿XAMPP encendido?</div>';
  }
}

function renderMisOfertas(lista) {
  const grid = document.getElementById('misOfertasGrid');
  if (lista.length === 0) {
    grid.innerHTML =
      '<div style="text-align:center; padding:40px; color:var(--gris-medio);">' +
      '<div style="font-size:48px; margin-bottom:16px;">📦</div>' +
      '<div style="font-size:16px;">Aún no tienes ofertas publicadas</div>' +
      '</div>';
    return;
  }
  const iconos    = { producto:'📦', servicio:'🛠️', conocimiento:'📚', experiencia:'🎭' };
  const badges    = { producto:'badge-red', servicio:'badge-blue', conocimiento:'badge-green', experiencia:'badge-yellow' };
  const etiquetas = { producto:'Producto', servicio:'Servicio', conocimiento:'Conocimiento', experiencia:'Experiencia' };
  const estadoColor = { activa:'badge-green', inactiva:'', intercambiada:'badge-blue' };
  const estadoLabel = { activa:'✅ Activa', inactiva:'⏸️ Inactiva', intercambiada:'🔄 Intercambiada' };

  grid.innerHTML = lista.map(function(o) {
    return '<div class="oc">' +
      '<div class="oc-img">' + (iconos[o.categoria] || '📦') +
      '<span class="badge ' + (badges[o.categoria] || '') + '" style="position:absolute;top:10px;left:10px;">' + (etiquetas[o.categoria] || o.categoria) + '</span>' +
      '<span class="badge ' + (estadoColor[o.estado] || '') + '" style="position:absolute;top:10px;right:10px;font-size:10px;">' + (estadoLabel[o.estado] || o.estado) + '</span>' +
      '</div>' +
      '<div class="oc-body">' +
      '<div class="oc-title">' + o.titulo + '</div>' +
      '<div class="oc-meta"><i class="fa fa-map-marker-alt"></i> ' + o.ciudad + ' &nbsp;·&nbsp; ' +
      (o.valor_estimado > 0 ? '$ ' + parseInt(o.valor_estimado).toLocaleString('es-CO') : 'Valor a convenir') +
      '</div></div>' +
      '<div class="oc-footer">' +
      '<button class="btn btn-ghost btn-sm" onclick="abrirModalEditar(' + o.id_oferta + ')"><i class="fa fa-edit"></i> Editar</button>' +
      '<button class="btn btn-secondary btn-sm" onclick="confirmarEliminar(' + o.id_oferta + ', \'' + o.titulo.replace(/'/g, "\\'") + '\')"><i class="fa fa-trash"></i> Eliminar</button>' +
      '</div></div>';
  }).join('');
}

function filtrarMisOfertas(boton, estado) {
  document.querySelectorAll('.tab-btn').forEach(function(b) { b.classList.remove('active'); });
  boton.classList.add('active');
  const filtradas = (estado === 'todos') ? todasMisOfertas : todasMisOfertas.filter(function(o) { return o.estado === estado; });
  renderMisOfertas(filtradas);
}

async function confirmarEliminar(id, titulo) {
  // confirm() muestra un popup de confirmación
  // Si el usuario cancela, no hacemos nada
  if (!confirm('¿Seguro que quieres eliminar "' + titulo + '"?\nEsta acción no se puede deshacer.')) {
    return; // El usuario canceló — salimos
  }

  try {
    // FormData es como un sobre donde metemos los datos
    // para enviarlos al servidor por POST
    const datos = new FormData();
    datos.append('id_oferta', id); // Metemos el ID al sobre

    // fetch() manda el sobre a eliminar_oferta.php
    // y espera la respuesta
    const respuesta = await fetch('eliminar_oferta.php', {
      method: 'POST',
      body: datos
    });

    // .json() abre el sobre de respuesta y lee el contenido
    const resultado = await respuesta.json();

    if (resultado.ok) {
      // Si funcionó mostramos toast de éxito
      showToast('🗑️ Oferta eliminada correctamente');
      // Recargamos la lista de mis ofertas
      // para que desaparezca la tarjeta eliminada
      cargarMisOfertas();
    } else {
      // Si algo salió mal mostramos el error
      showToast('❌ ' + resultado.mensaje);
    }

  } catch (error) {
    console.error('Error:', error);
    showToast('❌ Error de conexión');
  }
}
// --- LOGOUT ---
function logout() {
  window.location.href = 'cerrar_sesion.php';
}
// =============================================
// TRUEQUES REALES — Aceptar, Rechazar, Completar y Evaluar
// Usan api_trueques.php (PUT) y api_evaluaciones.php (POST)
// =============================================

// Después de un cambio recargamos la página (todo se llena desde PHP al cargar).
// Guardamos en qué sección estaba la persona para volver ahí y no al Inicio.
function recargarEnSeccion(seccion) {
  try { sessionStorage.setItem('seccionAlRecargar', seccion); } catch (e) {}
  setTimeout(() => location.reload(), 800);
}

// Cambia el estado de un trueque: 'aceptado', 'cancelado' (rechazar/cancelar) o 'completado'
async function cambiarEstadoTrueque(idTrueque, estado, boton) {
  const preguntas = {
    aceptado:   '¿Aceptar este trueque?',
    cancelado:  '¿Seguro que quieres rechazar o cancelar este trueque?',
    completado: '¿Marcar el trueque como completado? Las dos ofertas pasarán a "intercambiada".'
  };
  if (!confirm(preguntas[estado] || '¿Continuar?')) return;

  boton.disabled = true;

  // api_trueques.php lee el PUT con parse_str(), por eso URLSearchParams (no FormData)
  const cuerpo = new URLSearchParams();
  cuerpo.append('id_trueque', idTrueque);
  cuerpo.append('estado', estado);

  try {
    const respuesta = await fetch('api_trueques.php', { method: 'PUT', body: cuerpo });
    const resultado = await respuesta.json();

    if (resultado.status === 'success') {
      const avisos = { aceptado: '✅ Trueque aceptado', cancelado: '❌ Trueque cancelado', completado: '🎉 Trueque completado' };
      showToast(avisos[estado] || '✅ Listo');
      recargarEnSeccion('trueques');
    } else {
      showToast('❌ ' + resultado.mensaje);
      boton.disabled = false;
    }
  } catch (error) {
    console.error('Error:', error);
    showToast('❌ Error de conexión. Intenta de nuevo.');
    boton.disabled = false;
  }
}

// --- Evaluar un trueque completado ---
let evalIdTrueque = 0;
let evalPuntaje = 0;

function abrirEvaluar(boton) {
  evalIdTrueque = parseInt(boton.dataset.id, 10);
  document.getElementById('evalNombre').textContent = boton.dataset.nombre;
  document.getElementById('evalComentario').value = '';
  elegirEstrellas(0);   // sin estrellas al abrir
  showModal('modalEvaluar');
}

// Pinta las estrellas hasta la posición elegida y guarda el puntaje
function elegirEstrellas(n) {
  evalPuntaje = n;
  document.querySelectorAll('#evalEstrellas .star-btn').forEach(function (b) {
    b.classList.toggle('on', parseInt(b.dataset.v, 10) <= n);
  });
}

async function enviarEvaluacion(e) {
  e.preventDefault();
  if (evalPuntaje < 1) { showToast('⭐ Elige de 1 a 5 estrellas'); return; }

  const btn = document.getElementById('btnEnviarEval');
  btn.disabled = true;
  btn.textContent = 'Enviando...';

  // POST normal: api_evaluaciones.php lo lee desde $_POST
  const cuerpo = new URLSearchParams();
  cuerpo.append('id_trueque', evalIdTrueque);
  cuerpo.append('puntaje', evalPuntaje);
  cuerpo.append('comentario', document.getElementById('evalComentario').value.trim());

  try {
    const respuesta = await fetch('api_evaluaciones.php', { method: 'POST', body: cuerpo });
    const resultado = await respuesta.json();

    if (resultado.status === 'success') {
      showToast('⭐ ¡Gracias por tu evaluación!');
      closeModal('modalEvaluar');
      recargarEnSeccion('trueques');
    } else {
      showToast('❌ ' + resultado.mensaje);
      btn.disabled = false;
      btn.textContent = 'ENVIAR';
    }
  } catch (error) {
    console.error('Error:', error);
    showToast('❌ Error de conexión. Intenta de nuevo.');
    btn.disabled = false;
    btn.textContent = 'ENVIAR';
  }
}

// Al cargar: si veníamos de una acción sobre un trueque, abrimos esa sección
try {
  const seccionGuardada = sessionStorage.getItem('seccionAlRecargar');
  if (seccionGuardada) {
    sessionStorage.removeItem('seccionAlRecargar');
    showSection(seccionGuardada);
  }
} catch (e) {}
</script>
</body>
</html>
