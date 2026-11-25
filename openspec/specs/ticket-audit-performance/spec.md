# ticket-audit-performance Specification

## Purpose

Garantiza que el Historial de boletos cargue, pagine, ordene y filtre en un tiempo normal aunque la base tenga decenas de miles de boletos y de ediciones registradas.

## Requirements

### Requirement: Carga del Historial con mucho volumen
Con un volumen como el de producción (unos 40.000 boletos y 16.000 ediciones registradas), el Historial SHALL mostrar su primera página, con el total de resultados y ordenada por "Última actividad", en menos de 3 segundos medidos en el servidor. La carga MUST NOT terminar en un error por tiempo agotado.

#### Scenario: Entrar al Historial
- **GIVEN** la copia local de la base de producción
- **WHEN** un administrador entra al Historial sin filtros
- **THEN** la primera página aparece en menos de 3 segundos, con el total de boletos y ordenada por la actividad más reciente

### Requirement: Filtros y orden con mucho volumen
Con el mismo volumen, aplicar cualquier filtro del Historial (estado, "Realizado por", N° de boleto, pasajero o filtros de ediciones), cambiar de página o invertir el orden por "Última actividad" SHALL responder en menos de 3 segundos medidos en el servidor.

#### Scenario: Filtrar por ediciones
- **GIVEN** la copia local de la base de producción
- **WHEN** un administrador elige "Precio" en "Campo cambiado" y ordena por "Última actividad" ascendente
- **THEN** la lista se actualiza en menos de 3 segundos

### Requirement: Costo del Historial independiente del tamaño de las ediciones
Buscar las ediciones visibles de un boleto, propias o compartidas desde su ida o su vuelta, SHALL costar según las ediciones de ese pasajero en esa venta, no según el total de ediciones registradas. Agregar ediciones a otros boletos MUST NOT hacer más lento el Historial de forma notable.

#### Scenario: Muchas ediciones de otros boletos
- **GIVEN** un Historial que carga en menos de 3 segundos
- **WHEN** se registran miles de ediciones nuevas en boletos que no tienen otras ediciones
- **THEN** el Historial sigue cargando en menos de 3 segundos
