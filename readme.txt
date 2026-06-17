=== Mundial 2026 — Widgets (El Deportivo) ===
Requiere WordPress 5.8+ · PHP 7.4+ · Licencia GPLv2+
Versión 3.2.0

Partidos, calendario por fases, grupos, posiciones, resultados, goleadores
(Bota de Oro) y contador del Mundial 2026, con la identidad visual de El
Deportivo (amarillo/rojo/azul) y Colombia destacada automáticamente. Datos de
football-data.org consultados desde el servidor (sin CORS, token oculto, con caché).

== Instalación ==
1. Plugins → Añadir nuevo → Subir plugin → sube el .zip y activa.
2. Ajustes → Mundial 2026 → pega tu token (gratis en football-data.org/client/register).
3. Inserta los shortcodes.

== Shortcodes ==
[mundial_contador]                       Cuenta regresiva al inaugural. Attrs: fecha, titulo.
[mundial_calendario]                     Calendario con pestañas por fase. Colombia destacada.
[mundial_partidos limite="6"]            Próximos partidos.
[mundial_resultados limite="10"]         Resultados finalizados.
[mundial_grupos]                         Los 12 grupos (panel oscuro). Attrs: grupo="K", tema="claro".
[mundial_posiciones grupo="K"]           Tabla de un grupo.
[mundial_goleadores limite="8"]          Bota de Oro.
[mundial_iframe tipo="grupos" alto="640"] Cualquiera como iframe.

Embebido directo: https://TU-SITIO.com/?m26_embed=grupos

== Notas ==
- Colombia se detecta y destaca sola en partidos, grupos, tablas y goleadores.
- El grupo y rivales reales los entrega la API según el sorteo oficial.
- Tablas y goleadores se llenan a partir del 11 jun 2026.
- Verifica que tu token tenga acceso al torneo WC.

== Changelog ==
= 3.2.0 = [mundial_calendario]: filtros por país, grupo y fechas; paginación con
          "Cargar más" (6 partidos en desktop, 4 en mobile).
= 2.0.0 = Tema El Deportivo; widgets de calendario por fases, goleadores y contador;
          resaltado automático de Colombia; iframe ampliado.
= 1.0.0 = Versión inicial.
