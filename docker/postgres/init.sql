-- Rol y bases de la aplicación.
--
-- El rol `crokis` NO es superusuario ni tiene BYPASSRLS: esos roles se saltan
-- Row-Level Security, que es la segunda barrera de aislamiento entre talleres.
-- En producción, cambiá la contraseña y usá el mismo criterio.
CREATE ROLE crokis LOGIN PASSWORD 'crokis';

CREATE DATABASE crokis OWNER crokis;
CREATE DATABASE crokis_test OWNER crokis;
