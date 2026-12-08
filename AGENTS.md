# NovaFact — Reglas del proyecto

## Servicios locales con Nova Panel

Cuando una tarea requiera servicios locales, usa [Nova Panel](https://github.com/EdinsonSV/NovaPanel) como supervisor. Comprueba primero el endpoint MCP ya configurado o el predeterminado `http://127.0.0.1:4178/mcp` con `nova_status`. Si el panel está detenido, levántalo desde la carpeta que contiene los proyectos y deja el proceso corriendo:

```sh
node NovaPanel/panel.mjs
```

Conecta el cliente MCP por HTTP a la URL que imprime el panel, agregando `/mcp`. Reutiliza la instancia activa y evita levantar un segundo supervisor. Consulta `nova_status` antes de actuar. Usa `nova_start` para un servicio detenido y `nova_restart` o `nova_stop` para los servicios que gestione el panel. Comprueba el resultado con `nova_status` y consulta `nova_logs` para diagnosticar errores. Arranca solo los servicios que requiera la tarea.

Usa `fact-http` (8081). Inicia `fact-worker` o `fact-scheduler` únicamente cuando la tarea requiera procesar la cola o ejecutar tareas programadas de desarrollo.
