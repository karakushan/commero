<?php

namespace Commero\Support\Filament;

use DOMElement;
use Tiptap\Core\Extension;

/**
 * Adds an `align` attribute to rich editor image nodes so it survives the
 * JSON <-> HTML conversion done on the server. Mirrors the JS extension in
 * resources/js/rich-editor-image-double-click.js.
 */
class RichEditorImageAlignmentExtension extends Extension
{
    public const ALIGNMENTS = ['left', 'center', 'right'];

    public static $name = 'commeroImageAlignment';

    public function addGlobalAttributes(): array
    {
        return [
            [
                'types' => ['image'],
                'attributes' => [
                    'align' => [
                        'default' => null,
                        'parseHTML' => fn (DOMElement $DOMNode): ?string => static::normalize($DOMNode->getAttribute('data-align')),
                        'renderHTML' => fn ($attributes): array => static::render($attributes->align ?? null),
                    ],
                ],
            ],
        ];
    }

    public static function normalize(mixed $value): ?string
    {
        $value = is_scalar($value) ? strtolower(trim((string) $value)) : null;

        return in_array($value, static::ALIGNMENTS, true) ? $value : null;
    }

    /**
     * @return array<string, string>
     */
    public static function render(mixed $align): array
    {
        return match (static::normalize($align)) {
            'left' => ['data-align' => 'left', 'style' => 'float: left; margin: 0 1.5rem 1rem 0'],
            'right' => ['data-align' => 'right', 'style' => 'float: right; margin: 0 0 1rem 1.5rem'],
            'center' => ['data-align' => 'center', 'style' => 'display: block; margin-left: auto; margin-right: auto'],
            default => [],
        };
    }
}
