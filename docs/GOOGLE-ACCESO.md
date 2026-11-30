# Preparación del acceso con Google

La integración de inicio de sesión todavía está pendiente: instalar la biblioteca no activa el acceso ni crea un botón. No se debe habilitar hasta completar y verificar el flujo de vinculación y autenticación.

## Configuración en Google Cloud

1. Entre en https://console.cloud.google.com/ con la cuenta propietaria del proyecto y cree o seleccione el proyecto de SIREC 7D.
2. Abra **Google Auth Platform**. Configure la identidad de la aplicación y el correo de soporte. Para que personas con cuentas de Google externas a la organización puedan entrar, seleccione audiencia **External**.
3. Mantenga la aplicación en modo de prueba y agregue los correos de los usuarios que realizarán las primeras pruebas. Sólo esos usuarios podrán autorizarla mientras esté en ese modo.
4. En **Clients**, cree un cliente OAuth del tipo **Web application**. Para una prueba en la misma computadora agregue `http://localhost` como origen si la integración lo solicita. La dirección de redirección debe coincidir exactamente con el punto de retorno que proporcione la integración terminada; todavía no está disponible y no conviene adivinarla.
5. Conserve el ID de cliente y el secreto de cliente en la configuración privada del servidor. No los incluya en el repositorio ni envíe el secreto por chat.

Google permite HTTP para localhost en desarrollo; una IP privada como `192.168.123.182` no es una dirección de retorno OAuth admitida. Para pruebas desde teléfonos se necesita un dominio admitido con HTTPS, alcanzable desde esos dispositivos. Además, `localhost` en el teléfono designa al teléfono, no a la computadora.

La vinculación debe identificar al usuario de Google mediante su identificador estable `sub`, después de verificar el token y de que el usuario autentique su cuenta de SIREC. Coincidir sólo por correo puede asociar una cuenta equivocada, especialmente cuando hay direcciones genéricas o compartidas. El acceso debe preservar las restricciones de cuenta, sesión y permisos existentes.

Fuentes: [Google: OAuth para aplicaciones de servidor web](https://developers.google.com/identity/protocols/oauth2/web-server), [Google: OpenID Connect](https://developers.google.com/identity/openid-connect/openid-connect), [Google: audiencia de la aplicación](https://support.google.com/cloud/answer/15549945).
