<?php

namespace Kabinet\Tests\Form;

use Kabinet\Form\Form;
use Kabinet\Form\RichEditor;
use Kabinet\Infolist\HtmlEntry;
use Kabinet\Infolist\Infolist;
use Kabinet\Table\Table;
use Kabinet\Tests\TestCase;

/** A rich editor's HTML keeps the editor's markup only: what runs, styles or links elsewhere is removed. */
final class RichEditorTest extends TestCase
{
    public function test_the_editors_markup_is_kept(): void
    {
        $html = '<h2>Title</h2><p><strong>b</strong> <em>i</em> <u>u</u> <s>s</s> <a href="https://example.com">link</a></p><ul><li>one</li></ul>';

        $this->assertSame($html, RichEditor::make('body')->present($html));
        $table = '<table><caption>c</caption><colgroup span="2"><col span="1" /></colgroup><thead><tr><th colspan="2">h</th></tr></thead>'
            .'<tbody><tr><td rowspan="2">d</td></tr></tbody></table>';
        $this->assertSame($table, RichEditor::make('body')->present($table), 'tables are the editor\'s too');
        $this->assertArrayNotHasKey('markup', RichEditor::make('body')->schema('posts')['props'] ?? []);
    }

    public function test_an_editor_that_takes_pictures_keeps_them_and_only_safe_sources(): void
    {
        $editor = RichEditor::make('body')->attachments('public', 'articles');

        $this->assertSame('<p><img src="https://cdn.example.com/a.png" alt="a" width="4" /></p>', $editor->present('<p><img src="https://cdn.example.com/a.png" alt="a" width="4" onerror="x()"></p>'));
        $this->assertSame('<p><img /></p>', $editor->present('<p><img src="javascript:alert(1)"></p>'));
        $this->assertSame('<p>a</p>', RichEditor::make('body')->present('<p><img src="https://cdn.example.com/a.png">a</p>'), 'without attachments, no img');
    }

    public function test_scripts_handlers_styles_and_unsafe_links_are_removed(): void
    {
        $clean = RichEditor::make('body')->present('<p onclick="x()" style="color:red">hi<script>alert(1)</script><a href="javascript:alert(1)">a</a><img src=x onerror=y></p>');

        $this->assertSame('<p>hi<a>a</a></p>', $clean);
    }

    public function test_a_save_and_a_read_both_clean(): void
    {
        $form = Form::make([RichEditor::make('body')]);
        $saved = $form->validate(['body' => '<p>ok<script>x</script></p>'], (object) ['id' => 1, 'body' => null], $this->user);

        $this->assertSame(['body' => '<p>ok</p>'], $saved);
        $this->assertSame('<p>ok</p>', RichEditor::make('body')->present('<p>ok<iframe src="https://e.vil"></iframe></p>'));
    }

    public function test_an_html_entry_sends_only_the_editors_markup(): void
    {
        $this->assertSame('<p>ok</p>', HtmlEntry::make('about')->present('<p onclick="x()">ok<script>x</script></p>'));
        $this->assertNull(HtmlEntry::make('about')->present(null));
    }

    public function test_an_html_entry_cleans_as_the_forms_editor_with_its_key(): void
    {
        $form = Form::make([RichEditor::make('body')->allow(['div']), RichEditor::make('raw')->raw()]);
        $infolist = Infolist::make([HtmlEntry::make('body'), HtmlEntry::make('raw')])->for(new \stdClass, $form, Table::make());
        $html = '<div onclick="x()"><p>x</p></div>';

        $values = $infolist->read(new \stdClass, ['body' => $html, 'raw' => $html], new \stdClass)['values'];

        $this->assertSame('<div><p>x</p></div>', $values['body']);
        $this->assertSame($html, $values['raw']);
        [$body, $raw] = $infolist->schema();
        $this->assertContains('div', $body['props']['markup']['elements'], 'the entry describes the markup as its field does');
        $this->assertTrue($raw['props']['raw']);
    }

    public function test_a_computed_html_entry_is_cleaned_too(): void
    {
        $infolist = Infolist::make([HtmlEntry::make('summary')->computed(fn () => '<p onclick="x()">ok<script>x</script></p>')])
            ->for(new \stdClass, Form::make([]), Table::make());

        $this->assertSame('<p>ok</p>', $infolist->read(new \stdClass, [], new \stdClass)['values']['summary']);
    }

    public function test_allow_keeps_more_elements_and_attributes_on_every_kept_element(): void
    {
        $field = RichEditor::make('body')->allow(['DIV', 'span'], ['class', 'style']);

        $this->assertSame('<div class="a"><p style="color:red">x<span class="b">y</span></p><a href="https://e.com" class="c">l</a></div>',
            $field->present('<div class="a" onclick="x()"><p style="color:red">x<span class="b">y</span></p><a href="https://e.com" class="c">l</a><script>1</script></div>'));
        $markup = $field->schema('posts')['props']['markup'];
        $this->assertEqualsCanonicalizing([...array_keys(RichEditor::BASIC), 'div', 'span'], $markup['elements']);
        $this->assertSame(['class', 'colspan', 'href', 'rowspan', 'span', 'style'], $markup['attributes']);
        $sorted = $markup['elements'];
        sort($sorted);
        $this->assertSame($sorted, $markup['elements']);
        // Another field keeps the editor's markup only.
        $this->assertStringNotContainsString('div', RichEditor::make('other')->present('<div class="a"><p>x</p></div>'));
    }

    public function test_raw_keeps_the_html_as_given(): void
    {
        $field = RichEditor::make('body')->raw();

        $this->assertSame('<div onclick="x()">x</div>', $field->written('<div onclick="x()">x</div>'));
        $this->assertTrue($field->schema('posts')['props']['raw']);
        $this->assertArrayNotHasKey('markup', $field->schema('posts')['props']);
    }

    public function test_disallow_keeps_the_wide_set_less_some(): void
    {
        $field = RichEditor::make('body')->disallow(['IMG'], ['style']);
        $html = '<div class="a" style="color:red"><img src="https://e.com/x.png" /><font color="red">f</font>'
            .'<a href="javascript:alert(1)">j</a><a href="/rel" target="_blank">r</a></div>';

        $this->assertSame('<div class="a"><font color="red">f</font><a>j</a><a href="/rel" target="_blank">r</a></div>', $field->present($html));
        $markup = $field->schema('posts')['props']['markup'];
        $this->assertNotContains('img', $markup['elements']);
        $this->assertContains('font', $markup['elements']);
        $this->assertNotContains('style', $markup['attributes']);
        $this->assertContains('cellpadding', $markup['attributes']);
    }

    public function test_the_panel_default_is_what_a_field_without_its_own_keeps(): void
    {
        try {
            RichEditor::byDefault(['allow' => ['elements' => ['div']]]);
            $plain = RichEditor::make('body');
            $this->assertSame('<div>x</div>', $plain->present('<div>x</div>'));
            $this->assertContains('div', $plain->schema('posts')['props']['markup']['elements']);
            $this->assertSame('<p>x</p>', RichEditor::make('body')->allow([])->present('<div><p>x</p></div>'), 'its own wins');
            $this->assertSame('<div>x</div>', HtmlEntry::make('body')->present('<div>x</div>'), 'an entry without a field');

            RichEditor::byDefault(['raw' => true]);
            $this->assertSame(['raw' => true], array_intersect_key(RichEditor::make('body')->schema('posts')['props'], ['raw' => 1, 'markup' => 1]));

            RichEditor::byDefault(['component' => ['kabinet/TinyMce', ['license_key' => 'gpl']]]);
            $schema = RichEditor::make('body')->schema('posts');
            $this->assertSame('kabinet/TinyMce', $schema['component']);
            $this->assertSame('gpl', $schema['props']['license_key']);
            $this->assertSame('acme/Quill', RichEditor::make('body')->component('acme/Quill')->schema('posts')['component'], 'its own wins');
            $this->assertArrayNotHasKey('markup', $schema['props'], 'the markup default stays BASIC');
            try {
                RichEditor::byDefault(['component' => ['TinyMce']]);
                $this->fail('a component named without its vendor passed');
            } catch (\InvalidArgumentException $error) {
                $this->assertStringContainsString('vendor/Component', $error->getMessage());
            }
        } finally {
            RichEditor::byDefault([]);
        }
        foreach ([['allow' => ['elements' => ['script']]], ['raw' => false], ['allow' => [], 'raw' => true], ['keep' => []], ['allow' => ['tags' => []]]] as $bad) {
            try {
                RichEditor::byDefault($bad);
                $this->fail(json_encode($bad).' passed');
            } catch (\LogicException $error) {
                $this->assertStringContainsString('Panel `rich_text`', $error->getMessage());
            }
        }
    }

    public function test_the_boot_refuses_what_runs_and_raw_with_allow(): void
    {
        foreach ([
            [RichEditor::make('body')->allow(['div', 'Script']), '`<script>`'],
            [RichEditor::make('body')->allow(['div'], ['OnClick']), '`onclick`'],
            [RichEditor::make('body')->allow([], ['srcdoc']), '`srcdoc`'],
            [RichEditor::make('body')->allow(['div'])->raw(), '`raw`'],
            [RichEditor::make('body')->allow(['div'])->disallow(['img']), '`disallow`'],
            [RichEditor::make('body')->allow([], ['formaction']), '`formaction`'],
            [RichEditor::make('body')->allow([], ['xlink:href']), '`xlink:href`'],
        ] as [$field, $named]) {
            try {
                Form::make([$field])->validateDependencies('Resource `posts` form');
                $this->fail("{$named} passed");
            } catch (\LogicException $error) {
                $this->assertStringContainsString('Resource `posts` form field `body`', $error->getMessage());
                $this->assertStringContainsString($named, $error->getMessage());
            }
        }
    }
}
