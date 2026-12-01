# Sistema de Gestión Empresarial (ERP / POS / Contabilidad)

Aplicación web integral para la gestión comercial, control de inventario multidepósito, punto de venta (POS), cuentas corrientes y contabilidad automatizada por partida doble. Desarrollada con arquitectura cliente-servidor ligera en **PHP**, **MySQL** y **JavaScript Vanilla (SPA)**.

## Características principales

- **Dashboard ejecutivo:** métricas de ventas del día y alertas automáticas de productos por debajo del stock mínimo.
- **Punto de Venta (POS):**
  - Lectura rápida por código de barras, SKU o búsqueda por nombre.
  - Múltiples medios de pago combinables (`Efectivo`, `Tarjeta`, `Transferencia`) con cálculo automático de vuelto.
  - Emisión de `Ticket` o `Factura` y gestión de ventas a crédito con validación de límite por cliente.
- **Inventario multidepósito:**
  - Gestión de catálogo de productos (SKU, código de barras, costos, precios, stock mínimo/máximo).
  - Control de existencias por depósito/sucursal, ajustes manuales y transferencias entre depósitos con trazabilidad completa de movimientos.
- **Compras y proveedores:**
  - Creación de órdenes de compra, recepción de mercadería con actualización automática de **costo promedio ponderado** y gestión de cuentas por pagar.
- **Clientes y cuentas corrientes:** registro de clientes con límite de crédito asignado y seguimiento/cobro de saldos pendientes.
- **Arqueo de caja:** apertura, registro de ingresos/egresos manuales, cálculo esperado vs. real y cierre de caja por usuario.
- **Contabilidad automatizada (Partida Doble):**
  - Generación automática de asientos contables en compras, ventas, cobros y pagos.
  - Plan de cuentas jerárquico, **Libro Diario**, **Libro Mayor**, **Balance General**, **Estado de Resultados**, reporte de ventas diarias y análisis de **margen de utilidad por producto**.
- **Auditoría y roles:** registro histórico de acciones de usuarios y control de acceso por roles (`admin`, `cajero`, `deposito`, `contador`).

## Tecnologías utilizadas

- **Backend:** PHP 7.4+ (API RESTful en un único punto de entrada `api.php` mediante PDO).
- **Base de datos:** MySQL / MariaDB (`utf8mb4`).
- **Frontend:** HTML5, CSS3 (con soporte automático para modo claro/oscuro) y JavaScript ES6+ (SPA sin dependencias externas).

## Estructura del proyecto

```text
├── index.html          # Interfaz principal de la aplicación (SPA)
├── style.css           # Estilos generales, layout responsive y tema oscuro/claro
├── app.js              # Lógica del frontend, vistas dinámicas y consumo de la API
├── api.php             # API RESTful (rutas, lógica de negocio, stock y asientos)
├── database.sql        # Esquema de base de datos, tablas, plan de cuentas y usuario admin
├── datos_demo.sql      # Datos de prueba (productos, compras, ventas, movimientos y asientos)
└── test.php            # Script de diagnóstico de entorno (PHP, PDO MySQL y conteo de tablas)
