# Spec Delta

## ADDED Requirements

### Requirement: Marcar como manuales los boletos sin modo
El reparto SHALL ofrecer una opción para marcar como "manual" todos los boletos sin modo de precio, incluidos los eliminados. Es para una empresa que nunca usó el precio fijo. MUST NOT cambiar ningún precio ni seguro, y MUST correr en la misma transacción y con la misma verificación de totales que el reparto. Si el reparto se deshace, ningún boleto queda marcado. Sin la opción, ningún modo cambia.

#### Scenario: Boletos sin modo
- **GIVEN** un boleto solo ida a 50000 sin modo y un pasaje anterior con la ida a 100000 y la vuelta a 0, los dos sin modo
- **WHEN** se ejecuta el reparto con la opción de marcar manuales
- **THEN** el solo ida sigue en 50000 y queda "manual", y la ida y la vuelta valen 50000 y quedan "manual"

#### Scenario: Boletos con modo
- **GIVEN** un boleto "fijo" y otro "manual"
- **WHEN** se ejecuta el reparto con la opción de marcar manuales
- **THEN** los dos conservan su modo

#### Scenario: Boleto eliminado sin modo
- **GIVEN** un boleto eliminado sin modo
- **WHEN** se ejecuta el reparto con la opción de marcar manuales
- **THEN** el boleto queda "manual" y sigue eliminado

#### Scenario: Pasaje excluido del reparto
- **GIVEN** un pasaje anterior sin modo con la ida en Transferencia y la vuelta a 0 en Efectivo
- **WHEN** se ejecuta el reparto con la opción de marcar manuales
- **THEN** los precios no cambian y los dos boletos quedan "manual"

#### Scenario: Sin la opción
- **GIVEN** un boleto solo ida sin modo
- **WHEN** se ejecuta el reparto sin la opción
- **THEN** el boleto sigue sin modo

#### Scenario: Diferencia de totales
- **GIVEN** un dato que haría cambiar el total de un vendedor en un día
- **WHEN** se ejecuta el reparto con la opción de marcar manuales
- **THEN** ningún boleto queda repartido ni marcado como "manual"

#### Scenario: Simular con la opción
- **WHEN** se ejecuta el reparto en modo simulación con la opción de marcar manuales
- **THEN** el informe muestra además cuántos boletos se marcarían como "manual", sin modificar ningún boleto

#### Scenario: Segunda ejecución
- **GIVEN** un reparto con la opción ya ejecutado
- **WHEN** se vuelve a ejecutar con la opción
- **THEN** el informe muestra 0 boletos para marcar y ningún boleto cambia

#### Scenario: Sin rastro en el historial
- **WHEN** un boleto solo ida sin modo se marca como "manual"
- **THEN** su "Historial de ediciones" no registra ningún cambio
