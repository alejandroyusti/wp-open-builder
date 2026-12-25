# 0002. Dibujo en el servidor

**Estado:** aceptada, 25 de diciembre de 2026. Se revisa al cerrar la fase 1.

## Contexto

Lo que se ve en el editor debe ser igual a lo que ve el visitante. Los constructores que dibujan dos veces, en PHP y en JavaScript, arrastran diferencias y doble trabajo en cada elemento.

## Opciones

| Opción | A favor | En contra |
|---|---|---|
| **A. Solo PHP** | Cada elemento se programa una vez. Editor, sitio e IA usan lo mismo | En hosting lento, insertar un elemento puede tardar un instante |
| B. Plantilla compartida entre PHP y el navegador | Respuesta inmediata | Dos motores de plantillas que deben coincidir siempre |
| C. Dos veces, PHP y React | Lo más fluido | Doble trabajo y diferencias entre editor y sitio |

## Decisión

Opción A. El editor muestra la página real en un marco.

- **Sin esperar al servidor:** escribir texto, mover, cambiar estilos y deshacer. El navegador lo aplica directamente sobre la página mostrada.
- **Con el servidor:** insertar elementos o cambiar su estructura. Se pide solo el fragmento afectado y los pedidos seguidos se agrupan.

## Consecuencias

- Crear un elemento nuevo es escribir una definición y una plantilla.
- La velocidad del editor depende en parte del hosting.
- **Condición para revisar esta decisión:** en la fase 1 se mide en un hosting compartido real. Si insertar un elemento tarda más de medio segundo de forma habitual, se evalúa la opción B antes de seguir.
