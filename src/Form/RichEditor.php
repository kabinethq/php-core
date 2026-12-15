<?php

namespace Kabinet\Form;

use LogicException;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Reference\W3CReference;

/**
 * Formatted text; the value is HTML. Only the field's markup is kept (see the protocol's RichEditor), on save and
 * when sent: the client shows it as HTML, so anything else that reached the column, by any path, is never run.
 *
 * The markup is one of: the panel's default (`Kabinet::richText`, else BASIC), `allow` (BASIC and more),
 * `disallow` (WIDE less some) or `raw` (no cleaning).
 */
class RichEditor extends TextInput
{
    /** The built-in editor's markup, the attributes each element keeps. The same list in every backend. */
    public const BASIC = [
        'p' => [], 'br' => [], 'strong' => [], 'em' => [], 'u' => [], 's' => [], 'code' => [], 'pre' => [],
        'blockquote' => [], 'h2' => [], 'h3' => [], 'ul' => [], 'ol' => [], 'li' => [], 'hr' => [], 'a' => ['href'],
        'table' => [], 'caption' => [], 'colgroup' => ['span'], 'col' => ['span'], 'thead' => [], 'tbody' => [],
        'tfoot' => [], 'tr' => [], 'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'],
    ];

    /** Safe HTML, what `disallow` takes from. The same list in every backend. */
    public const WIDE_ELEMENTS = [
        'a', 'abbr', 'address', 'article', 'aside', 'b', 'bdi', 'bdo', 'blockquote', 'br', 'caption', 'center', 'cite',
        'code', 'col', 'colgroup', 'dd', 'del', 'details', 'dfn', 'div', 'dl', 'dt', 'em', 'figcaption', 'figure', 'font',
        'footer', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'i', 'img', 'ins', 'kbd', 'li', 'mark', 'ol', 'p',
        'pre', 'q', 'rp', 'rt', 'ruby', 's', 'samp', 'section', 'small', 'span', 'strong', 'sub', 'summary', 'sup',
        'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'time', 'tr', 'u', 'ul', 'var', 'wbr',
    ];

    /** Kept on every WIDE element. */
    public const WIDE_ATTRIBUTES = [
        'class', 'style', 'id', 'title', 'lang', 'dir', 'align', 'valign', 'width', 'height', 'colspan', 'rowspan', 'span',
        'href', 'target', 'rel', 'src', 'alt', 'cite', 'datetime', 'start', 'reversed', 'type', 'color', 'face', 'size',
        'border', 'cellpadding', 'cellspacing', 'scope', 'headers', 'abbr', 'open',
    ];

    /** What runs, loads or submits something: no `allow` keeps them. */
    private const UNSAFE = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'textarea', 'button', 'link', 'meta', 'base'];

    /** Besides any `on…` handler. */
    private const UNSAFE_ATTRIBUTES = ['srcdoc', 'formaction', 'xlink:href'];

    /** A URL (`href`, `src`, `cite`) keeps one of these schemes, or none (relative). */
    private const SCHEMES = ['http', 'https', 'mailto'];

    /** The panel's default markup (`Kabinet::richText`): what a field without its own gets. */
    private static array $default = [];

    /** The panel's editor (`Kabinet::richText`'s `component`), as `component` takes it: for a field without its own. */
    private static ?array $editor = null;

    /** @var array<string, HtmlSanitizer> by the markup they keep */
    private static array $sanitizers = [];

    /** `allow`, `disallow` or `raw`, as `Kabinet::richText` takes it; empty: the panel's default. */
    private array $markup = [];

    /** @var list<string> which of `allow`, `disallow` and `raw` were called: one at most */
    private array $chosen = [];

    /** How pictures put into the editor are checked and where they go (`attachments`); null: the editor takes none. */
    private ?ImageUpload $attachments = null;

    /**
     * Pictures put into the editor (pasted, dropped or picked) are uploaded at once to `disk` under `directory`, under
     * generated names, and the text holds their URLs (`Files::url`): the disk must serve its files. They are checked
     * as an ImageUpload's; `maxSize` in bytes. The markup keeps `<img>` with `src`, `alt`, `width` and `height`.
     * A picture taken out of the text, or put into a form never saved, stays on the disk.
     */
    public function attachments(string $disk, string $directory = '', ?int $maxSize = null): static
    {
        $image = ImageUpload::make($this->key)->disk($disk)->directory($directory === '' ? null : $directory)->hashedName();
        $this->attachments = $maxSize === null ? $image : $image->maxSize($maxSize);

        return $this;
    }

    /** The checks and the disk of pictures put into the editor, or null when it takes none. */
    public function attachmentField(): ?ImageUpload
    {
        return $this->attachments;
    }

    /**
     * BASIC and `elements` too, and `attributes` on every element kept: markup existing content relies on, such as
     * `->allow(['div', 'span'], ['class', 'style'])`. Nothing that runs (`script`, an `on…` handler) is allowed:
     * the panel fails at boot on it.
     *
     * @param  list<string>  $elements
     * @param  list<string>  $attributes
     */
    public function allow(array $elements, array $attributes = []): static
    {
        return $this->choose('allow', ['elements' => $elements, 'attributes' => $attributes]);
    }

    /**
     * WIDE, the safe HTML of pasted documents, less `elements` and `attributes`: `->disallow(['img'], ['style'])`.
     *
     * @param  list<string>  $elements
     * @param  list<string>  $attributes
     */
    public function disallow(array $elements = [], array $attributes = []): static
    {
        return $this->choose('disallow', ['elements' => $elements, 'attributes' => $attributes]);
    }

    /**
     * Stores and sends the HTML exactly as given, unsanitized (`props.raw`): only for content trusted users write.
     * The panel's own display still drops what can run; anything else that reads the column gets it as stored.
     */
    public function raw(): static
    {
        return $this->choose('raw', true);
    }

    /**
     * The panel's default markup (`Kabinet::richText`): the shape it takes, checked. `component` is the editor for
     * fields without their own, as `component` takes it: `['kabinet/TinyMce', ['license_key' => 'gpl']]`.
     */
    public static function byDefault(array $markup): void
    {
        $editor = $markup['component'] ?? null;
        unset($markup['component']);
        if ($editor !== null) {
            $editor = array_values((array) $editor);
            self::make('rich_text')->component(...$editor);
        }
        self::$default = self::normalized($markup, 'Panel `rich_text`');
        self::$editor = $editor;
    }

    public function validate(string $where): void
    {
        $where = "{$where} field `{$this->key}`";
        if (count($this->chosen) > 1) {
            throw new LogicException("{$where}: `".implode('`, `', $this->chosen).'` each set the whole markup; use one of them.');
        }
        self::normalized($this->markup, $where);
    }

    public function schema(string $resource): array
    {
        unset($this->props['markup'], $this->props['raw']);
        $this->props = [...$this->props, ...$this->markupProps()];
        if ($this->attachments !== null) {
            $this->props['attachments'] = ['accept' => $this->attachments->props['accept'], 'max_size' => $this->attachments->props['max_size']];
        }
        if (self::$editor !== null && ! $this->hasComponent()) {
            $this->component(...self::$editor);
        }

        return parent::schema($resource);
    }

    /** `props.markup`, the elements and attributes kept when they aren't BASIC's, or `props.raw`. */
    public function markupProps(): array
    {
        $kept = $this->kept();
        if ($kept === null) {
            return ['raw' => true];
        }
        $markup = self::flat($kept);

        return $markup === self::flat(self::BASIC) ? [] : ['markup' => $markup];
    }

    public function written(mixed $value): mixed
    {
        return is_string($value) ? $this->sanitize($value) : $value;
    }

    public function present(mixed $value): mixed
    {
        return is_string($value) ? $this->sanitize($value) : $value;
    }

    private function choose(string $how, mixed $what): static
    {
        $this->chosen[] = $how;
        $this->markup = [$how => $what];

        return $this;
    }

    private function sanitize(string $html): string
    {
        $kept = $this->kept();
        if ($kept === null) {
            return $html;
        }
        $id = serialize($kept);

        return (self::$sanitizers[$id] ??= self::sanitizer($kept))->sanitize($html);
    }

    /**
     * The attributes each kept element keeps, or null for `raw`.
     *
     * @return array<string, list<string>>|null
     */
    private function kept(): ?array
    {
        $markup = self::normalized($this->markup === [] ? self::$default : $this->markup, "Field `{$this->key}`");
        if (isset($markup['raw'])) {
            return null;
        }
        if (isset($markup['disallow'])) {
            $attributes = array_values(array_diff(self::WIDE_ATTRIBUTES, $markup['disallow']['attributes']));

            return $this->withPictures(array_fill_keys(array_diff(self::WIDE_ELEMENTS, $markup['disallow']['elements']), $attributes));
        }
        ['elements' => $elements, 'attributes' => $attributes] = $markup['allow'] ?? ['elements' => [], 'attributes' => []];
        $kept = [];
        foreach ([...array_keys(self::BASIC), ...$elements] as $element) {
            $kept[$element] = array_values(array_unique([...self::BASIC[$element] ?? [], ...$attributes]));
        }

        return $this->withPictures($kept);
    }

    /**
     * `kept` and, for an editor that takes pictures (`attachments`), `<img>` with what a picture needs.
     *
     * @param  array<string, list<string>>  $kept
     * @return array<string, list<string>>
     */
    private function withPictures(array $kept): array
    {
        if ($this->attachments !== null) {
            $kept['img'] = array_values(array_unique([...$kept['img'] ?? [], 'src', 'alt', 'width', 'height']));
        }

        return $kept;
    }

    /**
     * `markup` checked and lowercased (HTML names are case-insensitive: the sanitizer and the client compare them
     * lowercase); `where` names it in the boot error.
     */
    private static function normalized(array $markup, string $where): array
    {
        $how = array_keys($markup);
        if (count($how) > 1 || array_diff($how, ['allow', 'disallow', 'raw']) !== []) {
            throw new LogicException("{$where}: the markup is one of `allow`, `disallow` or `raw`, not `".implode('`, `', $how).'`.');
        }
        if (isset($markup['raw'])) {
            return $markup['raw'] === true ? $markup : throw new LogicException("{$where}: `raw` is `true`.");
        }
        $how = $how[0] ?? null;
        if ($how === null) {
            return [];
        }
        $names = $markup[$how];
        if (! is_array($names) || array_diff(array_keys($names), ['elements', 'attributes']) !== []) {
            throw new LogicException("{$where}: `{$how}` has `elements` and `attributes`, lists of names.");
        }
        $lower = fn (mixed $list) => is_array($list) && array_filter($list, 'is_string') === $list
            ? array_values(array_map('strtolower', $list))
            : throw new LogicException("{$where}: `{$how}` has `elements` and `attributes`, lists of names.");
        $names = ['elements' => $lower($names['elements'] ?? []), 'attributes' => $lower($names['attributes'] ?? [])];
        if ($how === 'allow') {
            foreach (array_intersect($names['elements'], self::UNSAFE) as $element) {
                throw new LogicException("{$where}: `allow` can't keep `<{$element}>`, which runs or loads something.");
            }
            foreach ($names['attributes'] as $attribute) {
                if (str_starts_with($attribute, 'on') || in_array($attribute, self::UNSAFE_ATTRIBUTES, true)) {
                    throw new LogicException("{$where}: `allow` can't keep the attribute `{$attribute}`, which runs something.");
                }
            }
        }

        return [$how => $names];
    }

    /** @param  array<string, list<string>>  $kept */
    private static function flat(array $kept): array
    {
        $elements = array_keys($kept);
        $attributes = array_values(array_unique(array_merge([], ...array_values($kept))));
        sort($elements);
        sort($attributes);

        return ['elements' => $elements, 'attributes' => $attributes];
    }

    /** @param  array<string, list<string>>  $kept */
    private static function sanitizer(array $kept): HtmlSanitizer
    {
        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(self::SCHEMES)->allowRelativeLinks()
            ->allowMediaSchemes(self::SCHEMES)->allowRelativeMedias();
        foreach ($kept as $element => $attributes) {
            $config = $config->allowElement($element, $attributes);
        }
        // An element that isn't kept goes, its content stays (`<div><p>x</p></div>` keeps `<p>x</p>`), as Rust's and
        // Go's sanitizers do; only an unsafe one (`script`, `style`) goes with its content.
        $known = array_keys(W3CReference::BODY_ELEMENTS);
        foreach (array_diff([...$known, ...self::WIDE_ELEMENTS, ...array_keys(self::BASIC)], array_keys($kept), self::UNSAFE) as $element) {
            $config = $config->blockElement($element);
        }

        return new HtmlSanitizer($config);
    }
}
