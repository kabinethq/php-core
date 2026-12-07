<?php

namespace Kabinet\Tests\Form;

use Kabinet\Form\Form;
use Kabinet\Form\RichEditor;
use Kabinet\Infolist\HtmlEntry;
use Kabinet\Tests\TestCase;

/** A rich editor's HTML keeps the editor's markup only: what runs, styles or links elsewhere is removed. */
final class RichEditorTest extends TestCase
{
    public function test_the_editors_markup_is_kept(): void
    {
        $html = '<h2>Title</h2><p><strong>b</strong> <em>i</em> <u>u</u> <s>s</s> <a href="https://example.com">link</a></p><ul><li>one</li></ul>';

        $this->assertSame($html, RichEditor::clean($html));
    }

    public function test_scripts_handlers_styles_and_unsafe_links_are_removed(): void
    {
        $clean = RichEditor::clean('<p onclick="x()" style="color:red">hi<script>alert(1)</script><a href="javascript:alert(1)">a</a><img src=x onerror=y></p>');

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
}
