# ADR 0012 — Credenciales de primer acceso con cambio obligatorio

- **Estado:** aceptado
- **Fecha:** 2026-12-02

## Decisión

Toda cuenta creada por un tercero nace con contraseña inicial igual al DNI de
su persona y la bandera `users.must_change_password`; el panel bloquea toda
ruta hasta que el titular cambia la contraseña. El identificador de acceso es
el correo (`users.email`), no el DNI.

## Porqué

- El alta ocurre en campo, sin canal de entrega segura de contraseñas: el DNI
  lo conocen operador y asesor el mismo día.
- La contraseña la fija otro, nunca el titular: sin cambio obligatorio, el DNI
  queda como contraseña permanente de toda la flota.
- El DNI no puede ser identificador universal: jefaturas y `super_admin` no
  tienen fila en `personas`.
- El login ya está rate-limiteado por requisito de seguridad del proyecto; el
  cambio obligatorio acota la ventana de la credencial débil a un primer uso.

## Alternativas descartadas

| Alternativa | Por qué no |
|---|---|
| Contraseña elegida por el operador en el alta | Queda registrada o compartida; el titular nunca la eligió |
| Contraseña aleatoria enviada por correo | Sin entrega de correo confiable en la operación de campo |
| Login por DNI | `users` no tiene DNI: jefaturas y `super_admin` no tienen `personas` |
| Expiración de sesión / doble factor | Otra decisión, todavía no definida (`docs/dominio/acceso.md` §8) |

## Consecuencias

- Obligatorio: `users.must_change_password` (boolean, default false), bandera
  fijada por el alta y por el restablecimiento en la edición.
- Obligatorio: middleware de panel que redirige toda ruta autenticada a la
  página de cambio, salvo logout y la propia página.
- Prohibido: operar el panel con la credencial inicial.
- Costo aceptado: el DNI es una contraseña débil durante la ventana entre el
  alta y el primer inicio; lo mitigan el cambio obligatorio y el rate-limit de
  login.
