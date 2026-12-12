<body>
    
<h1>Veterinaria</h1>
<h2>Registro de datos</h2>

<form action="GuardarRegistro.php" method="POST">

    <label>Nombre:</label>
    <input 
    type="text" 
    name="nombre" 
    required>
    <br><br>

    <label>Apellidos:</label>
    <input 
    type="text" 
    name="apellidos" 
    required>
    <br><br>

    <label>Teléfono:</label>
    <input 
    type="tel" 
    name="telefono" 
    required>
    <br><br>

    <label>Correo electrónico:</label>
    <input 
    type="email" 
    name="correo" 
    required>
    <br><br>

    <label>Dirección:</label>
    <input 
    type="text" 
    name="direccion"
    required>
    <br><br>

    <label>Nombre Usuario</label>
    <input 
    type="text" 
    name="user"
    required>
    <br><br>

     <label>Contraseña:</label>
    <input 
    type="password" 
    name="contrasena" 
    required>
    <br><br>

     <label>Confirmar contraseña:</label>
    <input 
    type="password" 
    name="contrasena" 
    required>
    <br><br>

    <button type="submit">Crear cuenta</button>

</form>

<p>
        <a href="index.html">Volver al inicio</a>
    </p>

<script src="https://code.jquery.com/jquery-3.4.1.slim.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/popper.js@1.16.0/dist/umd/popper.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.4.1/dist/js/bootstrap.min.js"></script>

</body>