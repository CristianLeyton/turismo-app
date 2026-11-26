# Spec Delta

## ADDED Requirements

### Requirement: Elegir fecha dentro de la clase del boleto
En "Elegir fecha", si el boleto es "fijo" y tiene clase registrada, el cliente SHALL ver como elegibles solo los asientos libres de esa clase. Los de otras clases MUST verse no disponibles. El cliente MUST NOT poder cambiar de clase: si en el viaje no quedan asientos de su clase, ve "No quedan asientos de {clase} en este viaje. Elegí otro horario o comunicate con boletería." Los boletos sin clase registrada eligen cualquier asiento, como hasta ahora.

#### Scenario: Boleto en planta baja
- **GIVEN** un boleto pendiente "fijo" de un cliente registrado en "Planta baja"
- **WHEN** el cliente abre "Elegir fecha" y elige fecha y horario
- **THEN** solo puede elegir asientos "Planta baja"

#### Scenario: Sin asientos de su clase
- **GIVEN** el mismo boleto y un viaje sin asientos "Planta baja" libres
- **WHEN** el cliente elige ese horario
- **THEN** ve "No quedan asientos de Planta baja en este viaje. Elegí otro horario o comunicate con boletería."

#### Scenario: Pedido manipulado
- **GIVEN** el mismo boleto
- **WHEN** el cliente confirma enviando un asiento "Planta alta"
- **THEN** la fecha no se asigna y ve que el asiento no es de la clase de su boleto

#### Scenario: Boleto anterior a las clases
- **GIVEN** un boleto pendiente vendido antes de las clases
- **WHEN** el cliente abre "Elegir fecha"
- **THEN** puede elegir cualquier asiento libre, como antes
