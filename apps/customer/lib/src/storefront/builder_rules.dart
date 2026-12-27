/// The picture rules of the visual dish builder, kept free of widgets so they
/// can be tested directly: which layers a selection shows, in which order,
/// and where each sits in a stack.
library;

import 'package:flutter/foundation.dart';

import '../data/models.dart';
import 'item_rules.dart';

/// One picture on the builder's canvas.
@immutable
class BuilderLayer {
  const BuilderLayer({required this.key, required this.art, required this.option});

  /// Stable while the choice stays chosen, so the canvas animates only what changed.
  final String key;
  final LayerArt art;
  final MenuOption option;

  @override
  bool operator ==(Object other) => other is BuilderLayer && other.key == key && other.art == art;

  @override
  int get hashCode => Object.hash(key, art);
}

/// The pictures [selection] puts on [product], bottom first: the steps in menu
/// order and, within a step, in the order they were chosen. In a stack, the
/// parts that close it (a bun's crown) go on top of everything.
List<BuilderLayer> layersFor(MenuProduct product, OptionSelection selection) {
  final chosen = selection.options(product);
  return [
    for (final option in chosen)
      if (option.layer case final art?) BuilderLayer(key: 'o${option.id}', art: art, option: option),
    if (product.builderScene?.isStack ?? false)
      for (final option in chosen)
        if (option.layerTop case final art?) BuilderLayer(key: 't${option.id}', art: art, option: option),
  ];
}

/// How far a stacked layer sinks into the one below, as a share of the
/// thinner of the two: enough to close the gaps between photographed layers,
/// whose edges drip and curl, while each still shows.
const double stackOverlap = 0.6;

/// How much a stack layer is enlarged in its round tile: a bun or a patty is
/// shown whole, a thin slice or a sauce close enough to recognise.
double stackTileZoom(double aspect) => aspect <= 0 ? 1 : (0.22 / aspect).clamp(1.0, 2.6);

/// Where each layer of a stack sits, in widths of the stack: its bottom
/// above the board and its height. [aspects] are bottom first.
({List<({double bottom, double height})> layers, double height}) stackLayout(List<double> aspects) {
  final layers = <({double bottom, double height})>[];
  var top = 0.0;
  for (final (index, aspect) in aspects.indexed) {
    final height = aspect > 0 ? aspect : 0.0;
    final bottom = index == 0 ? 0.0 : top - stackOverlap * (height < layers.last.height ? height : layers.last.height);
    layers.add((bottom: bottom, height: height));
    top = bottom + height;
  }
  return (layers: layers, height: top);
}

/// The index of the step to show after [selection] changed in step [current]:
/// the next one once a one-choice step is answered, else the same.
int stepAfterChoice(MenuProduct product, OptionSelection selection, int current, SelectionChange change) {
  final groups = product.optionGroups;
  if (current < 0 || current >= groups.length - 1) return current;
  final group = groups[current];
  final answered = change == SelectionChange.selected || change == SelectionChange.swapped;
  return group.isSingle && answered && selection.countIn(group) == 1 ? current + 1 : current;
}
