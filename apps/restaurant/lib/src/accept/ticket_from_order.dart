import '../board/order_summary.dart';
import '../data/models.dart';
import '../printing/ticket.dart';

/// Builds a kitchen ticket / receipt from a board [Order].
///
/// `Order` doesn't keep its raw JSON, so this maps the parsed model field by
/// field (the same fields `TicketData.fromOrderJson` reads). [colorName]
/// puts a drive-thru car's colour in the ticket's language.
TicketData ticketFromOrder(
  Order order, {
  String brandName = '',
  String branchName = '',
  String Function(String color) colorName = _asTyped,
}) {
  final address = order.delivery?.address;
  final driveThru = order.driveThru;
  final vehicle = driveThru?.vehicle;
  final color = vehicle?.color;
  final deliverTo = address == null
      ? ''
      : [
          addressLine(address),
          ?address.directions,
        ].where((part) => part.trim().isNotEmpty).join(' · ');
  return TicketData(
    code: order.code,
    type: switch (order.type) {
      OrderType.pickup => TicketOrderType.pickup,
      OrderType.driveThru => TicketOrderType.driveThru,
      OrderType.delivery || OrderType.unknown => TicketOrderType.delivery,
    },
    placedAt: order.timing.placedAt,
    promisedAt: order.timing.promisedAt,
    lines: List.unmodifiable([
      for (final item in order.items)
        TicketLine(
          quantity: item.quantity,
          name: item.name,
          options: List.unmodifiable([
            for (final option in item.options)
              if (option.name.isNotEmpty) option.name,
          ]),
          notes: item.notes,
          unitPrice: item.unitPrice,
          lineTotal: item.lineTotal,
        ),
    ]),
    brandName: brandName,
    branchName: branchName.isNotEmpty ? branchName : (order.branch?.name ?? ''),
    customerName: order.customer?.name,
    customerPhoneLast4: order.customer?.phoneLast4,
    deliveryAddress: deliverTo.isEmpty ? null : deliverTo,
    car: driveThru == null
        ? null
        : TicketCar(
            plate: vehicle?.plate ?? '',
            color: color == null ? null : colorName(color),
            make: vehicle?.make,
            lane: driveThru.laneLabel,
          ),
    notes: order.notes,
    currency: order.money.currency,
    subtotal: order.money.subtotal,
    deliveryFee: order.money.deliveryFee,
    discount: order.money.discount,
    total: order.money.total,
    paymentMethod: order.payment.method == PaymentMethod.unknown
        ? 'cash'
        : order.payment.method.wire,
    paymentStatus: order.payment.status,
  );
}

String _asTyped(String color) => color;
