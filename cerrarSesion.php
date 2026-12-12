<?php

// INICIAR SESIÓN
session_start();

// ELIMINAR VARIABLES DE SESIÓN
session_unset();

// DESTRUIR LA SESIÓN
session_destroy();

// REDIRIGIR AL INICIO
header('Location: index.html');
exit;

?>