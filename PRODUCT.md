# Product

<!-- impeccable:product-schema 1 -->

> Inferido del encargo y del código (2026-12-09); el dueño trabaja en remoto y pidió autonomía. Los puntos marcados *(inferido)* están pendientes de confirmar.

## Platform

web

## Users
- **Empresa (operador de la plataforma):** da de alta barberías, les envía su enlace de acceso, configura Apple/Google Wallet una vez para todas.
- **Dueño de barbería:** gestiona su negocio desde el móvil o el ordenador del mostrador: diseño de la tarjeta, clientes, sellos, promociones y equipo.
- **Barbero:** en el local, con el móvil en la mano y entre cliente y cliente, sella la tarjeta escaneando con la cámara el QR del cliente.
- **Cliente de la barbería:** escanea el QR del local, rellena su nombre y contacto en segundos y guarda la tarjeta en Wallet o como web.

## Product Purpose
Sustituir la tarjeta de cartón con sellos por una tarjeta digital con la marca de cada barbería, que vive en el móvil del cliente y se sella en un segundo. Éxito: más clientes que vuelven, cero cartones perdidos, sello sin fricción en el mostrador.

## Positioning
Hecha solo para barberías: sello escaneando un QR dinámico antifraude, tarjeta en Apple/Google Wallet o PWA sin instalar nada, y cada barbería con su propio diseño. *(inferido)*

## Operating Context
Mostrador de barbería, luz cálida de local, manos ocupadas, prisas entre cortes. Clientes en el sillón o en la puerta con el móvil. El dueño revisa números por la noche desde el móvil.

## Capabilities and Constraints
- Laravel + Blade + Alpine + Tailwind; CSP estricta con nonce (sin scripts ni estilos inline de terceros, sin handlers inline).
- Sin peticiones a terceros desde el navegador (RGPD): fuentes autoalojadas.
- Colores, logo y textos de la tarjeta los decide cada barbería (la tarjeta del cliente y el alta se tiñen con su marca).
- Apple Wallet requiere cuenta Apple Developer de pago; Google Wallet es gratis; la tarjeta web funciona siempre.
- Español de España.

## Brand Commitments
Nombre: BarberPass. Sin logotipo propio todavía. *(inferido: tono cercano, de oficio, sin jerga técnica)*

## Evidence on Hand
No hay clientes, testimonios, cifras ni precios reales. No inventar ninguno. La tarjeta de fidelidad renderizada (componente `loyalty-card`) es la demostración real del producto.

## Product Principles
1. El sello tiene que ser más rápido que el cartón.
2. La marca de la barbería manda en todo lo que ve el cliente; BarberPass se queda detrás.
3. Nada simulado: sin datos inventados, sin promesas que el producto no cumple.
4. Funciona en cualquier móvil sin instalar nada.
