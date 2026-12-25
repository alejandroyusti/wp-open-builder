# 0011. Versiones mínimas

**Estado:** aceptada, 25 de diciembre de 2026

## Contexto

Pedir versiones nuevas simplifica el código y mejora la seguridad, pero deja fuera sitios. Datos de WordPress.org del 23 de diciembre de 2026.

## Opciones para PHP

| Opción | Sitios que cumplen | A favor | En contra |
|---|---|---|---|
| **A. PHP 8.2** | 70 % | Permite usar `league/oauth2-server`, que lo exige | El resto debe cambiar la versión en su hosting |
| B. PHP 7.4 | 95 % | Llega a casi todos | La autorización habría que programarla a mano o con una versión vieja |
| C. PHP 8.3 | 49 % | Soporte de seguridad por más tiempo | Deja fuera a la mitad |

## Opciones para WordPress

| Opción | Sitios que cumplen | A favor | En contra |
|---|---|---|---|
| **A. WordPress 7.0** | 75 % | Trae las piezas de IA del núcleo | Deja fuera sitios sin actualizar |
| B. WordPress 6.9 | 80 % | Algo más de alcance | Sin AI Client ni pantalla de conexiones, más casos que probar |
| C. WordPress 7.2 | 50 % | Permisos declarados de fábrica en cada capacidad | Deja fuera a la mitad |

## Decisión

PHP 8.2 y WordPress 7.0. Se prueba cada cambio desde esas versiones hasta las más nuevas.

## Consecuencias

- El soporte de seguridad de PHP 8.2 termina el 31 de diciembre de 2026. Los mínimos se revisan antes de publicar la 1.0.
- Si un sitio no cumple, el plugin no se activa y explica qué cambiar en el hosting, sin romper el sitio.

## Fuentes

- [Estadísticas de PHP](https://api.wordpress.org/stats/php/1.0/) y [de WordPress](https://api.wordpress.org/stats/wordpress/1.0/)
- [Requisitos de `league/oauth2-server`](https://packagist.org/packages/league/oauth2-server)
- [Versiones de PHP con soporte](https://www.php.net/supported-versions.php)
