# Negocios ganados → Facturación

El negocio nace en el CRM. Cuando se gana, Facturación lo muestra para cargarle las cuotas y
facturarlo. **Facturación pregunta; el CRM sólo contesta**: no hay copias que sincronizar.

## Regla en el CRM

Para pasar un negocio a una etapa de tipo *ganada* tiene que tener **empresa con CUIT válido**. Si
la empresa no lo tiene, se pide al mover de etapa (o en el formulario) y queda guardado en ella.

## Pedido

`GET /api/v1/negocios-ganados` (todos, hasta 500, del más nuevo al más viejo) o `?id=N` (uno).

Firma igual que el resto de la API v1 (`md/INTEGRACION-WEB.md`), con una clave de permiso
**Negocios ganados (Facturación)**, que se genera en *API*. La clave de la web no sirve acá, y ésta
no sirve para escribir.

## Respuesta

```json
{
  "ok": true,
  "recortado": false,
  "negocios": [{
    "id": 7, "nombre": "Soporte anual", "descripcion": null,
    "importe": "1500.50", "moneda": "ARS", "ganado_en": "2026-12-30 10:00:00", "propietario": "Brian",
    "empresa": { "id": 3, "nombre": "ACME SA", "cuit": "20170310897", "direccion": "Mitre 10" },
    "contacto": { "nombre": "Ana", "email": "ana@acme.com", "telefono": null }
  }]
}
```

`empresa` y `contacto` pueden venir en `null`, y `cuit` también (negocios importados ya ganados).

Errores: `401` firma o clave, `403 sin_permiso`, `404 no_encontrado` (no existe, está en la papelera
o no está ganado), `429` cupo, `503 modulo_apagado`.
