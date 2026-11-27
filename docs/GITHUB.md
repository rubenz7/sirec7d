# Preparación para GitHub

El sistema y la aplicación móvil son repositorios Git locales independientes. Antes de publicar, revisa `git status --short` y `git ls-files --others --exclude-standard` en ambas carpetas. No incluyas bases de datos, respaldos, archivos de participantes, fotografías privadas, claves, contraseñas, configuraciones locales ni códigos QR de acceso.

Las dependencias y el almacenamiento se excluyen mediante `.gitignore`. Los archivos `composer.lock` y `package-lock.json` deben conservarse para instalaciones reproducibles. Los repositorios todavía no tienen remoto ni commit inicial.

Una vez revisados los archivos, crea un repositorio privado vacío en GitHub para cada proyecto y configura su dirección:

```powershell
git add .
git diff --cached --stat
git commit -m "Versión inicial"
git branch -M main
git remote add origin URL_DEL_REPOSITORIO
git push -u origin main
```

Ejecuta los comandos por separado en `C:\wamp64\www\concilio` y `C:\wamp64\www\concilioapp`, con la URL correspondiente. Revisa el contenido del primer commit antes de subirlo; `.gitignore` no detecta por sí solo todos los secretos que pudieran haberse escrito dentro de archivos de código o documentación.
