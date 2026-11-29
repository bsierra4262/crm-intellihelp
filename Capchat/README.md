# Verificación anti-bots del formulario de consulta

El formulario de **intellihelp.tech/diagnostico-sin-cargo/** tiene una verificación invisible en lugar de un captcha.
La persona no ve nada ni tiene que tocar casillas ni elegir semáforos. A un bot no le alcanza con mandar el
formulario.

- **Por qué no un captcha de Google o de Cloudflare:** hay que abrir cuenta en otro servicio, y mandan los datos de
  cada visitante a ese servicio, lo que obligaría a cambiar la política de privacidad (Ley 25.326).
- **Por qué se hizo:** el 27/11/2026 un bot ("Daniel Semly") completó el formulario con el mismo texto en todos los
  campos.

## Cómo funciona

1. **Reto al empezar.** Cuando la persona empieza a completar el formulario, la página le pide al servidor un reto
   firmado.
2. **Cálculo antes de enviar.** La página busca sola un número que, junto con el reto, dé un hash SHA-256 que empiece
   con `000`. Tarda unos 60 milisegundos en una computadora.
3. **Lo que controla el servidor:**
   - que el reto esté firmado por él;
   - que la cuenta esté bien hecha;
   - que hayan pasado **al menos 3 segundos** desde que se pidió el reto;
   - que no tenga más de 6 horas.
4. **Filtro de contenido.** Si pasó todo pero el texto tiene pinta de bot, se descarta sin avisar: el mismo texto en
   nombre, empresa y mensaje, o un enlace en el nombre o la empresa. El mismo filtro está en el CRM,
   `entrada_web_spam()`.

Al bot que fue rápido o escribió como bot se le contesta "ok", igual que a una consulta real, para que no aprenda a
esquivarlo. Pero no sale el correo a info@ ni se crea nada en el CRM.

## Las fotos

Pedidos reales contra la web publicada, el 28/11/2026. El panel oscuro de las fotos de personas lo agregamos para
mostrar lo que pasa por detrás; en la web no aparece.

| Caso | Qué muestra |
|---|---|
| [01 · Persona escribiendo](01-persona-escribiendo.png) | Mientras escribe, la página ya pidió el reto. La persona no ve nada distinto. |
| [02 · Persona escribiendo, enviada](02-persona-escribiendo-enviada.png) | Tardó más de 3 segundos, así que se envía sin ninguna espera. |
| [03 · Autocompletar, enviando](03-autocompletar-esperando.png) | El navegador completó todo de golpe y tocó "Enviar" al instante: el botón dice "Enviando…" mientras la página espera lo que falta para los 3 segundos. |
| [04 · Autocompletar, enviada](04-autocompletar-enviada.png) | La página esperó 3,7 segundos y la consulta llegó bien. Una persona real nunca queda afuera. |
| [05 · Bots](05-bots.png) | Tres bots reales. El que manda el formulario directo es rechazado. El que envía en 1 segundo y el que escribe como el bot del 27/11 reciben "ok", pero no generan nada. |

## Dónde está el código

- **Web (repo WEB-ITH):**
  - `TEMPLATE-NICO/api/_crm.php`: `crm_reto_nuevo()` y `crm_reto_valido()`;
  - `TEMPLATE-NICO/api/contact.php`: el reto y los filtros;
  - `TEMPLATE-NICO/js/agenda.js`: el cálculo y la espera.
- **CRM:** `app/web/app/crm.php`, `entrada_web_spam()`, y la API `api/v1/entrada`.
