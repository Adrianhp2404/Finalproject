# BarberPass · sistema visual

Mundo: **el sillón de barbero**. Vinilo granate acolchado en canales, cromo, pespunte marfil y el negro del reposapiés.

## Tokens (tailwind.config.js)
| Rol | Token | Valor |
|---|---|---|
| Vinilo (marca, botones) | `vinyl-600` / `700` / `800` | #6B1626 / #561120 / #4A0F1A |
| Cromo (placas, neutros) | `chrome-50…600` | #F7F8F9 … #4A5158 |
| Pespunte | `stitch` | #EADFCB |
| Reposapiés (texto, fondos oscuros) | `pedal` | #140B0D |
| Suelo de los paneles | `floor` | #F3F1EF |

Tipografía autoalojada (`resources/fonts`): **Big Shoulders Display** 800 en mayúsculas para rótulos (`font-display`), **Figtree** para texto (`font-sans`).

## Componentes (resources/css/app.css)
- `.bp-upholstery` fondo tapizado (portada, login, cierre). `.on-vinyl` cambia el foco a pespunte.
- `.bp-plate` placa cromada con tornillos: acción principal sobre vinilo. `x-wordmark`: la placa de fábrica.
- `.bp-btn` / `.bp-btn-ghost` botones de trabajo en paneles; `.bp-panel` contenedor; `.bp-h` título de sección; `.bp-input`.
- `.bp-stitch` / `.bp-stitch-x` pespunte discontinuo como borde y separador.
- `x-icon` iconos de trazo propio (1.8 px); nunca emojis como iconos.
- `.bp-card` tarjeta de fidelidad: usa los colores de **cada barbería** (variables `--bp-*`); el mundo BarberPass no la tiñe.

## Reglas
- Portada (Persuade): vinilo a página completa, la tarjeta real sellable como prueba. Paneles (Operate): suelo claro, vinilo solo en navegación y acciones.
- Un único momento de movimiento: el sello que cae (`bp-press`), respetando `prefers-reduced-motion`.
- La zona del cliente (`/b/…`, `/c/…`) manda la marca de la barbería; BarberPass queda en el pie.
