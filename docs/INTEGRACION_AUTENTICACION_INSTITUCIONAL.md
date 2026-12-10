# Autenticación institucional de Certificaciones

## Alcance

RRHH2029 emite un token firmado de 60 segundos para la audiencia exclusiva `certificaciones`. Certificaciones verifica la firma, comprueba emisor, audiencia y vencimiento, y luego crea su propia sesión local, independiente de `RRHH2029SESSID`.

El formulario de Certificaciones envía las credenciales al servicio institucional por HTTPS; RRHH2029 las valida sin crear una sesión de RRHH. Cuando ya existe una sesión de RRHH, Certificaciones intercambia esa sesión por un token sin redirigir al formulario de RRHH. Cerrar Certificaciones solo elimina su propia sesión.

Los roles, habilitación, firmas, PIN y auditorías permanecen en Certificaciones. La promoción administrativa requiere seguir existiendo en `cert_admin_institucional`; no se deriva de un rol de RRHH.

## Configuración segura

1. En RRHH2029 copie `config/institutional_auth.local.php.example` como `config/institutional_auth.local.php`.
2. Genere una clave RSA privada fuera de los directorios versionados y conceda lectura únicamente a la cuenta de Apache. Configure su ruta como `private_key`.
3. Configure `openssl_conf` si el servicio PHP no hereda `OPENSSL_CONF`.
4. En `rendicion_cuentas/includes/config.local.php`, sin versionarlo, agregue:

```php
define('CERT_INSTITUTIONAL_AUTH_URL', 'https://servidor/rrhh2029/public/?route=/integration/institutional/token');
define('CERT_INSTITUTIONAL_ISSUER', 'rrhh2029');
define('CERT_INSTITUTIONAL_PUBLIC_KEY', 'C:/certificaciones_privado/rrhh2029-institutional-auth-public.pem');
define('CERT_INSTITUTIONAL_CA_FILE', 'C:/certificaciones_privado/localhost-ca.pem');
```

La clave privada no se comparte con Certificaciones ni se incorpora a Git. La clave pública puede distribuirse mediante un canal administrado.

## Validación antes de retirar el respaldo local

1. Verificar que la posición 25583 esté habilitada y asociada como administradora en `cert_accesos`, `cert_identidades` y `cert_admin_institucional`.
2. Iniciar sesión institucional con esa cuenta y comprobar el panel administrativo, firmas, PIN y auditorías.
3. Probar usuario habilitado, usuario no habilitado, contraseña incorrecta, token vencido y cierre de sesión en ambas aplicaciones.
4. Solo después de esas evidencias puede retirarse el formulario local de respaldo.

## Recuperación

Para detener el nuevo emisor sin tocar usuarios ni sesiones existentes, establezca `enabled` en `false` en `institutional_auth.local.php`. Certificaciones mostrará indisponibilidad institucional y el respaldo local permanecerá operativo.
