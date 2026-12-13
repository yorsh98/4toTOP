SET time_zone = "+00:00";
INSERT INTO funcionarios(nombre,rol,email,fecha_cumpleanos,deleted_at) VALUES
('Febrero <b>demo</b>','demo','hidden@example.test','1984-02-29',NULL),
('Diciembre','demo','b@example.test','1990-12-22',NULL),
('Eliminado','demo','c@example.test','1990-11-22',NOW());
INSERT INTO ttypp_registros(rit,fecha_asignacion,created_at,jueces,deleted_at) VALUES
('LimitePrevio',NULL,'2025-09-07 03:59:59',NULL,NULL),
('Legado',NULL,'2025-09-07 04:00:00',NULL,NULL),
('SiguienteDia',NULL,'2025-09-08 03:00:00',NULL,NULL),
('Eliminado','2025-09-07',NULL,NULL,NOW()),
('Preferente','2025-09-09','2025-09-07 12:00:00',NULL,NULL),
('RIT-DEMO','2025-09-07',NULL,'Juez <b>demo</b>',NULL);
INSERT INTO accesos_directos(grupo,nombre,url,activo) VALUES
('Pruebas','Sistema Demo','https://demo.pjud/',1),
('Pruebas','Inactivo','https://example.org/',0);
INSERT INTO documentos(categoria,nombre,archivo,activo,publico,deleted_at) VALUES
('documento','Ficha Demo','doc/ficha.docx',1,1,NULL),
('documento','Privado','doc/interno.pdf',1,0,NULL),
('documento','Inactivo','doc/inactivo.pdf',0,1,NULL),
('documento','Eliminado','doc/baja.pdf',1,1,NOW()),
('procedimiento','Manual Demo','proc/manual.pdf',1,1,NULL);
INSERT INTO guias(nombre_completo,rut,email,telefono1,institucion) VALUES
('Contacto Demo','RUT-RESERVA','guia@example.test','1234','11');
INSERT INTO buscadorsentencias(rit,ano,materia,fecha_decision,instancia) VALUES
(136,2025,'Materia Demo','2025-12-01','Prueba A'),
(137,2025,'Otra materia','2025-09-01','Prueba B');
