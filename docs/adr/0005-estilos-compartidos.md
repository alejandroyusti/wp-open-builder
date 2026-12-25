# 0005. Estilos compartidos

**Estado:** aceptada, 25 de diciembre de 2026

## Contexto

Cambiar un botón debería poder cambiar todos los iguales, y cada página debería cargar solo los estilos que usa. A la vez, quien empieza no tiene por qué saber qué es una clase de CSS.

## Opciones

| Opción | A favor | En contra |
|---|---|---|
| **A. Clases compartidas y una hoja por página** | Un cambio se aplica en todos los iguales. Páginas ligeras | El editor debe dejar claro si se cambia uno o todos |
| B. Estilos en cada elemento | Muy fácil de entender | Los cambios se repiten uno por uno y la página pesa más |
| C. Clases de utilidad, tipo Tailwind | La IA las conoce muy bien | Difíciles para quien no programa |

## Decisión

Opción A.

- Un elemento puede tener clases compartidas y además estilos propios. Lo propio gana.
- Cada estilo admite variantes por dispositivo y por estado. Los cortes de dispositivo son configurables.
- Los nombres son los reales de CSS, para que la IA y los desarrolladores no aprendan otro idioma.
- El panel pregunta "¿solo este o todos los iguales?" sin hablar de clases. La vista de clases existe para quien la quiera.
- Las hojas se generan al guardar, a partir del árbol de elementos, y solo con lo usado.

## Consecuencias

- Una tabla lleva la cuenta de qué documento usa qué clase, variable o componente. Un cambio regenera solo esas páginas.
- Un único compilador de estilos sirve al editor y al sitio, probado con los mismos ejemplos.
- La especificidad es baja y pareja, para que el tema y el CSS propio se puedan combinar sin `!important`.
