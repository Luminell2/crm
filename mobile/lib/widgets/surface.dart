import 'package:flutter/material.dart';

import '../theme.dart';

/// Card with the app's hover and press feedback: lifts 2px and firms its
/// border on hover, dips slightly while pressed.
class HoverCard extends StatefulWidget {
  const HoverCard({super.key, required this.child, this.onTap, this.padding = const EdgeInsets.all(16), this.color});

  final Widget child;
  final VoidCallback? onTap;
  final EdgeInsetsGeometry padding;
  final Color? color;

  @override
  State<HoverCard> createState() => _HoverCardState();
}

class _HoverCardState extends State<HoverCard> {
  bool _hover = false;
  bool _pressed = false;

  @override
  Widget build(BuildContext context) {
    final c = CrmColors.of(context);
    final interactive = widget.onTap != null;
    final lifted = interactive && _hover;
    final radius = BorderRadius.circular(12);

    return MouseRegion(
      cursor: interactive ? SystemMouseCursors.click : MouseCursor.defer,
      onEnter: (_) => setState(() => _hover = true),
      onExit: (_) => setState(() => _hover = false),
      child: AnimatedScale(
        scale: _pressed ? 0.99 : 1,
        duration: const Duration(milliseconds: 90),
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 160),
          curve: Curves.easeOut,
          transform: Matrix4.translationValues(0, lifted ? -2 : 0, 0),
          decoration: BoxDecoration(
            color: widget.color ?? c.card,
            borderRadius: radius,
            border: Border.all(color: lifted ? c.borderStrong : c.border),
            boxShadow: [
              if (lifted)
                BoxShadow(color: Colors.black.withValues(alpha: 0.06), blurRadius: 16, offset: const Offset(0, 6)),
            ],
          ),
          child: Material(
            type: MaterialType.transparency,
            child: InkWell(
              borderRadius: radius,
              onTap: widget.onTap,
              onHighlightChanged: interactive ? (v) => setState(() => _pressed = v) : null,
              child: Padding(padding: widget.padding, child: widget.child),
            ),
          ),
        ),
      ),
    );
  }
}

/// Keeps content at a readable width on tablets and desktop browsers.
class Readable extends StatelessWidget {
  const Readable({super.key, required this.child, this.maxWidth = 760, this.padding = EdgeInsets.zero});

  final Widget child;
  final double maxWidth;

  /// Inside the width limit, so edges line up with [PageTitle].
  final EdgeInsetsGeometry padding;

  @override
  Widget build(BuildContext context) => Align(
    alignment: Alignment.topCenter,
    // Without this Align grows to all the height it is offered (e.g. in a bottom bar).
    heightFactor: 1,
    child: ConstrainedBox(
      constraints: BoxConstraints(maxWidth: maxWidth),
      child: Padding(padding: padding, child: child),
    ),
  );
}

/// Small uppercase-free section label with an optional count and action.
class SectionHeader extends StatelessWidget {
  const SectionHeader(this.title, {super.key, this.count, this.action, this.color});

  final String title;
  final int? count;
  final Widget? action;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Row(
        children: [
          Expanded(
            child: Row(
              children: [
                Flexible(
                  child: Text(
                    title,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.titleSmall?.copyWith(color: color),
                  ),
                ),
                if (count != null) ...[
                  const SizedBox(width: 6),
                  Text('$count', style: monoStyle(context, color: color)),
                ],
              ],
            ),
          ),
          if (action != null) ...[const SizedBox(width: 8), action!],
        ],
      ),
    );
  }
}

/// AppBar title that lines up with the centred content column on wide screens.
/// Use with `titleSpacing: 0`.
class PageTitle extends StatelessWidget {
  const PageTitle(this.text, {super.key, this.maxWidth = 760, this.trailing});

  final String text;
  final double maxWidth;

  /// Page-level action kept on the content column's right edge, not the window's.
  final Widget? trailing;

  @override
  Widget build(BuildContext context) => Readable(
    maxWidth: maxWidth,
    padding: const EdgeInsets.symmetric(horizontal: 16),
    child: Row(
      children: [
        Expanded(child: Text(text)),
        ?trailing,
      ],
    ),
  );
}
