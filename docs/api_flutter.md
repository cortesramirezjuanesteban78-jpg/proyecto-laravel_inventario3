# Guía y Documentación de la API REST — SuperFresco (Flutter / Dart)

Esta API ha sido construida con **Laravel Sanctum**, proporcionando autenticación basada en tokens Bearer y control de acceso basado en roles (`administrador`, `empleado`, `cliente`).

---

## 1. Configuración de Red para Flutter / Dart

Al conectarse desde un emulador o dispositivo móvil físico, la URL base cambia respecto a `localhost`:

| Entorno de Prueba | URL Base recomendada |
|---|---|
| **Emulador de Android (Google / AVD)** | `http://10.0.2.2:8000/api` (o puerto de Laragon) |
| **Simulador de iOS** | `http://127.0.0.1:8000/api` |
| **Dispositivo Físico (WiFi)** | `http://<IP_LOCAL_DE_TU_PC>:8000/api` (ej: `http://192.168.1.15:8000/api`) |
| **Flutter Web / Desktop** | `http://127.0.0.1:8000/api` |

> [!NOTE]
> Recuerda ejecutar las migraciones pendientes cuando inicies MySQL en Laragon:
> ```bash
> php artisan migrate
> ```
> Para servir el proyecto en la red local y permitir conexiones móviles:
> ```bash
> php artisan serve --host=0.0.0.0 --port=8000
> ```

---

## 2. Formato Estándar de Respuesta (JSON)

Todas las respuestas de la API devuelven una estructura uniforme:

### Éxito (`200 OK` / `201 Created`):
```json
{
  "success": true,
  "message": "Operación realizada con éxito.",
  "data": { ... }
}
```

### Error de Validación (`422 Unprocessable Content`):
```json
{
  "success": false,
  "message": "Errores de validación.",
  "errors": {
    "email": ["Este correo ya se encuentra registrado."]
  }
}
```

### Error de Autenticación / Permisos (`401` / `403`):
```json
{
  "success": false,
  "message": "No tienes permisos suficientes para realizar esta acción."
}
```

---

## 3. Resumen de Endpoints Disponibles

### 🔐 Autenticación y Perfil
| Método | Endpoint | Acceso | Descripción |
|---|---|---|---|
| `POST` | `/api/auth/register` | Público | Registro de cliente con generación automática de token |
| `POST` | `/api/auth/login` | Público | Inicio de sesión, retorna usuario y Bearer Token |
| `GET` | `/api/auth/me` | Autenticado | Obtiene datos del usuario en sesión |
| `PUT` | `/api/auth/profile` | Autenticado | Actualiza nombres, teléfono y contraseña |
| `POST` | `/api/auth/logout` | Autenticado | Revoca el token actual |
| `POST` | `/api/auth/logout-all` | Autenticado | Cierra sesión en todos los dispositivos |

---

### 📦 Catálogo de Productos
| Método | Endpoint | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/api/productos` | Público / Auth | Lista paginada con filtros (`search`, `categoria_id`, `solo_con_stock`, `stock_bajo`, `per_page`) |
| `GET` | `/api/productos/{id}` | Público / Auth | Detalle del producto con categoría y proveedor |
| `POST` | `/api/productos` | Admin / Empleado | Crear producto (soporta archivo `imagen_archivo` o `imagen_url`) |
| `POST` / `PUT` | `/api/productos/{id}` | Admin / Empleado | Actualizar producto (POST soporta multipart en Flutter) |
| `DELETE` | `/api/productos/{id}` | Admin / Empleado | Eliminar producto |
| `PATCH` | `/api/productos/{id}/toggle-estado` | Admin / Empleado | Activar o desactivar producto |

---

### 🏷️ Categorías
| Método | Endpoint | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/api/categorias` | Público / Auth | Listado de categorías con conteo de productos |
| `GET` | `/api/categorias/{id}` | Público / Auth | Detalle de categoría con lista de productos activos |
| `POST` | `/api/categorias` | Admin | Crear categoría |
| `PUT` | `/api/categorias/{id}` | Admin | Actualizar categoría |
| `DELETE` | `/api/categorias/{id}` | Admin | Eliminar categoría (si no tiene productos asociados) |

---

### 🛒 Ventas y Pedidos (POS / App Móvil)
| Método | Endpoint | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/api/ventas` | Autenticado | Historial de ventas (Clientes ven solo sus compras; Admins todas) |
| `GET` | `/api/ventas/{id}` | Autenticado | Detalle completo de una venta con productos |
| `POST` | `/api/ventas` | Autenticado | Registrar venta/pedido (descuenta stock, crea auditoría y alerta) |
| `GET` | `/api/ventas/{id}/factura` | Autenticado | Datos estructurados de la factura para pintar en widgets Flutter |
| `GET` | `/api/ventas/{id}/factura/pdf`| Autenticado | Descarga directa de la factura en formato PDF |
| `DELETE`| `/api/ventas/{id}` | Admin | Cancelar o eliminar venta |

#### Formato para crear una venta (`POST /api/ventas`):
```json
{
  "metodo_pago": "efectivo", // "efectivo" | "tarjeta" | "transferencia"
  "estado": "completada",    // "pendiente" | "completada"
  "id_cliente": 1,           // Opcional si es cajero; automático si es cliente
  "items": [
    { "id_producto": 1, "cantidad": 2 },
    { "id_producto": 4, "cantidad": 1 }
  ]
}
```

---

### 📊 Almacén e Inventario en Tiempo Real
| Método | Endpoint | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/api/inventario` | Admin / Empleado | Resumen general con KPIs de bodega y lista de stock |
| `GET` | `/api/inventario/stock-live` | Admin / Empleado | Estado en vivo con semáforos (`OK`, `BAJO`, `AGOTADO`) |
| `GET` | `/api/inventario/movimientos`| Admin / Empleado | Historial de entradas, salidas y ajustes de inventario |
| `POST` | `/api/inventario/{id}/mover` | Admin / Empleado | Registrar movimiento manual de stock (`entrada`, `salida`, `ajuste`) |

---

### 👥 Clientes
| Método | Endpoint | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/api/clientes` | Autenticado | Listado de clientes registrados (soporta `search`) |
| `GET` | `/api/clientes/{id}` | Autenticado | Detalle del cliente |
| `POST` | `/api/clientes` | Admin / Empleado | Crear nuevo cliente |
| `PUT` | `/api/clientes/{id}` | Admin / Empleado | Actualizar datos del cliente |

---

### 🚚 Proveedores
| Método | Endpoint | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/api/proveedores` | Admin | Listado de proveedores registrados |
| `GET` | `/api/proveedores/{id}` | Admin | Detalle del proveedor y productos que surte |
| `POST` | `/api/proveedores` | Admin | Crear proveedor |
| `PUT` | `/api/proveedores/{id}` | Admin | Actualizar proveedor |
| `DELETE`| `/api/proveedores/{id}` | Admin | Eliminar proveedor |
| `PATCH` | `/api/proveedores/{id}/toggle-estado` | Admin | Activar / desactivar proveedor |

---

### 📈 Dashboard y Reportes
| Método | Endpoint | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/api/dashboard` | Autenticado | Estadísticas y tarjetas adaptadas al rol del usuario |
| `GET` | `/api/reportes` | Admin | Datos analíticos del año (ventas mensuales, compras, top 10) |
| `GET` | `/api/reportes/export/pdf` | Admin | Descarga del informe anual en PDF |

---

### 👤 Gestión de Usuarios (Admin)
| Método | Endpoint | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/api/usuarios` | Admin | Listado con filtros por rol y búsqueda |
| `GET` | `/api/usuarios/{id}` | Admin | Detalle de cuenta |
| `POST` | `/api/usuarios` | Admin | Crear usuario con rol asignado |
| `PUT` | `/api/usuarios/{id}` | Admin | Modificar usuario |
| `PATCH` | `/api/usuarios/{id}/cambiar-rol` | Admin | Promover a empleado, cliente o admin |
| `PATCH` | `/api/usuarios/{id}/toggle-estado` | Admin | Suspender / activar cuenta |
| `DELETE`| `/api/usuarios/{id}` | Admin | Eliminar cuenta |

---

## 4. Ejemplo de Implementación en Flutter (Dart)

### A. Cliente HTTP Base con Dio o Http (`api_service.dart`)

```dart
import 'dart:convert';
import 'package:http/http.dart' as http;

class ApiService {
  // Ajusta la IP según tu entorno (10.0.2.2 en emulador Android)
  static const String baseUrl = 'http://10.0.2.2:8000/api';
  static String? _token;

  static void setToken(String token) {
    _token = token;
  }

  static Map<String, String> _headers() {
    final headers = {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
    };
    if (_token != null) {
      headers['Authorization'] = 'Bearer $_token';
    }
    return headers;
  }

  // 1. Iniciar Sesión
  static Future<Map<String, dynamic>> login(String email, String password) async {
    final url = Uri.parse('$baseUrl/auth/login');
    final response = await http.post(
      url,
      headers: _headers(),
      body: jsonEncode({
        'email': email,
        'password': password,
        'device_name': 'flutter_android',
      }),
    );

    final data = jsonDecode(response.body);
    if (response.statusCode == 200 && data['success'] == true) {
      _token = data['data']['token'];
    }
    return data;
  }

  // 2. Obtener Catálogo de Productos
  static Future<List<dynamic>> getProductos({String? search, int? categoriaId}) async {
    final queryParams = <String, String>{};
    if (search != null) queryParams['search'] = search;
    if (categoriaId != null) queryParams['categoria_id'] = categoriaId.toString();

    final url = Uri.parse('$baseUrl/productos').replace(queryParameters: queryParams);
    final response = await http.get(url, headers: _headers());

    if (response.statusCode == 200) {
      final json = jsonDecode(response.body);
      return json['data']['data']; // Lista paginada de Laravel
    } else {
      throw Exception('Error al cargar productos');
    }
  }

  // 3. Crear una Venta / Pedido Móvil
  static Future<Map<String, dynamic>> crearVenta({
    required String metodoPago,
    required List<Map<String, dynamic>> items,
  }) async {
    final url = Uri.parse('$baseUrl/ventas');
    final response = await http.post(
      url,
      headers: _headers(),
      body: jsonEncode({
        'metodo_pago': metodoPago,
        'items': items, // [{"id_producto": 1, "cantidad": 2}]
      }),
    );

    return jsonDecode(response.body);
  }
}
```

