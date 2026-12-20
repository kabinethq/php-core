<?php

namespace Kabinet\Tests\Form;

use Kabinet\Form\FileInput;
use Kabinet\Form\FileUpload;
use Kabinet\Form\Form;
use Kabinet\Form\NumberInput;
use Kabinet\Form\Repeater;
use Kabinet\Form\RichEditor;
use Kabinet\Form\Select;
use Kabinet\Form\TextInput;
use Kabinet\Form\Toggle;
use Kabinet\Http\UploadedFile;
use Kabinet\Tests\TestCase;
use Kabinet\Validation\ValidationError;

/**
 * A form's checks of input: `accept` as an action's form takes values, `validate` as a record's
 * create or update does. The messages are the protocol's.
 */
final class ValidationTest extends TestCase
{
    public function test_a_required_field_must_be_sent(): void
    {
        $this->assertErrors(['name' => ['The Name field is required.']], Form::make([TextInput::make('name')->required()]), []);
    }

    public function test_blank_text_does_not_fill_a_required_field(): void
    {
        $this->assertErrors(['name' => ['The Name field is required.']], Form::make([TextInput::make('name')->required()]), ['name' => '   ']);
    }

    public function test_text_longer_than_max_length_fails(): void
    {
        $this->assertErrors(
            ['name' => ['The Name field must not be greater than 5 characters.']],
            Form::make([TextInput::make('name')->maxLength(5)]),
            ['name' => 'abcdef'],
        );
    }

    public function test_max_length_counts_characters_not_bytes(): void
    {
        $this->assertSame(['name' => 'ґґґґґ'], Form::make([TextInput::make('name')->maxLength(5)])->accept(['name' => 'ґґґґґ'], $this->user));
    }

    public function test_max_length_rejects_a_value_that_is_not_text(): void
    {
        $this->assertErrors(['name' => ['The Name field must be a string.']], Form::make([TextInput::make('name')->maxLength(5)]), ['name' => 12]);
    }

    public function test_a_number_below_min_fails(): void
    {
        $this->assertErrors(['qty' => ['The Qty field must be at least 1.']], Form::make([NumberInput::make('qty')->min(1)]), ['qty' => 0]);
    }

    public function test_a_number_above_max_fails(): void
    {
        $this->assertErrors(['port' => ['The Port field must not be greater than 65535.']], Form::make([NumberInput::make('port')->max(65535)]), ['port' => 65536]);
        $this->assertSame(65535, NumberInput::make('port')->max(65535)->schema('posts')['props']['max']);
    }

    public function test_min_rejects_a_value_that_is_not_a_number(): void
    {
        $this->assertErrors(['qty' => ['The Qty field must be a number.']], Form::make([NumberInput::make('qty')->min(1)]), ['qty' => 'many']);
    }

    public function test_a_value_of_the_wrong_type_fails_after_the_rules(): void
    {
        $this->assertErrors(['name' => ['The Name field must be text.']], Form::make([TextInput::make('name')]), ['name' => 5]);
    }

    public function test_an_action_number_field_takes_integers_only(): void
    {
        $this->assertErrors(['qty' => ['The Qty field must be a number.']], Form::make([NumberInput::make('qty')]), ['qty' => 1.5]);
    }

    public function test_a_record_number_field_takes_decimals_unless_its_column_is_integer(): void
    {
        $form = Form::make([NumberInput::make('price')]);
        $record = (object) ['id' => 1, 'price' => 1.0];

        $this->assertSame(['price' => 2.5], $form->validate(['price' => 2.5], $record, $this->user));

        $this->records->integers = ['price'];
        $this->expectValidationErrors(['price' => ['The Price field must be a number.']], fn () => $form->validate(['price' => 2.5], $record, $this->user));
    }

    public function test_a_toggle_takes_only_booleans(): void
    {
        $this->assertErrors(['active' => ['The Active field must be true or false.']], Form::make([Toggle::make('active')]), ['active' => 1]);
    }

    public function test_a_select_takes_only_its_options(): void
    {
        $this->assertErrors(
            ['status' => ['The selected Status is invalid.']],
            Form::make([Select::make('status')->options(['draft' => 'Draft'])]),
            ['status' => 'gone'],
        );
    }

    public function test_a_dependent_select_takes_only_the_options_its_parents_allow(): void
    {
        $form = Form::make([
            Select::make('country')->options(['ua' => 'Ukraine', 'pl' => 'Poland']),
            Select::make('city')->dependsOn(['country'])->options([
                ['value' => 'kyiv', 'label' => 'Kyiv', 'depends' => ['country' => ['ua']]],
                ['value' => 'krakow', 'label' => 'Kraków', 'depends' => ['country' => ['pl']]],
            ]),
        ]);

        $this->assertSame(['country' => 'ua', 'city' => 'kyiv'], $form->accept(['country' => 'ua', 'city' => 'kyiv'], $this->user));
        $this->assertErrors(['city' => ['The selected City is invalid.']], $form, ['country' => 'pl', 'city' => 'kyiv']);
    }

    public function test_every_invalid_field_gets_its_first_message(): void
    {
        $form = Form::make([TextInput::make('name')->required()->maxLength(5), NumberInput::make('qty')->min(1)]);

        $this->assertErrors(['name' => ['The Name field is required.'], 'qty' => ['The Qty field must be at least 1.']], $form, ['qty' => 0]);
    }

    public function test_accept_drops_keys_the_form_does_not_declare(): void
    {
        $this->assertSame(['name' => 'Desk'], Form::make([TextInput::make('name')])->accept(['name' => 'Desk', 'is_admin' => true], $this->user));
    }

    public function test_a_field_readonly_for_the_user_ignores_their_input(): void
    {
        $form = Form::make([TextInput::make('name'), NumberInput::make('price')->min(0)->readonly(fn (object $user) => $user->id !== 1)]);

        // Not even validated: the control sends what it holds, which isn't the user's mistake.
        $this->assertSame(['name' => 'Desk'], $form->for($this->user)->accept(['name' => 'Desk', 'price' => -5], $this->user));
    }

    public function test_min_length_and_a_rule_of_the_app_s_own(): void
    {
        $form = Form::make([TextInput::make('slug')->minLength(3)->rule(fn (string $slug) => str_contains($slug, ' ') ? 'The :attribute has a space.' : null)]);

        $this->assertErrors(['slug' => ['The Slug field must be at least 3 characters.']], $form, ['slug' => 'ab']);
        $this->assertErrors(['slug' => ['The Slug has a space.']], $form, ['slug' => 'a b c']);
        $this->assertSame(['slug' => 'abc'], $form->accept(['slug' => 'abc'], $this->user));
        $this->assertSame(3, $form->schema('links')[0]['props']['minLength']);
    }

    public function test_a_create_only_field_is_written_on_create_and_ignored_after(): void
    {
        $form = Form::make([TextInput::make('slug')->required()->createOnly(), TextInput::make('url')]);

        $this->assertSame(['slug' => 'abc', 'url' => 'x'], $form->validateValues(['slug' => 'abc', 'url' => 'x'], null, $this->user));
        // Not even validated: the control sends what it holds.
        $this->assertSame(['url' => 'y'], $form->validateValues(['slug' => '', 'url' => 'y'], ['slug' => 'abc', 'url' => 'x'], $this->user));
        $this->assertSame('create', $form->schema('links')[0]['props']['editable']);
    }

    public function test_a_sync_rule_on_an_update_never_reads_a_create_only_value(): void
    {
        $form = Form::make([
            TextInput::make('kind')->createOnly(),
            TextInput::make('code')->sync(['kind'], fn (array $values) => ['readonly' => $values['kind'] === 'fixed', 'value' => 'FIX']),
        ]);
        $current = ['kind' => 'free', 'code' => 'abc'];

        $this->assertSame(['code' => 'mine'], $form->validateValues(['kind' => 'fixed', 'code' => 'mine'], $current, $this->user));
        $this->assertFalse($form->statesFor(['kind' => 'fixed'], $current, $this->user)['code']['readonly'], 'the sync endpoint reads as a save does');
        $this->assertTrue($form->statesFor(['kind' => 'fixed'], null, $this->user)['code']['readonly'], 'a create reads it');
    }

    public function test_a_field_readonly_for_another_user_is_written(): void
    {
        $form = Form::make([NumberInput::make('price')->readonly(fn (object $user) => $user->id !== 7)]);

        $this->assertSame(['price' => 5], $form->for($this->user)->accept(['price' => 5], $this->user));
    }

    public function test_a_field_hidden_from_the_user_ignores_their_input(): void
    {
        $form = Form::make([TextInput::make('name'), TextInput::make('cost')->required()->visible(fn () => false)]);

        $this->assertSame(['name' => 'Desk'], $form->for($this->user)->accept(['name' => 'Desk', 'cost' => '10'], $this->user));
    }

    public function test_accept_neither_checks_nor_passes_on_a_field_visible_when_hides(): void
    {
        $form = Form::make([
            Toggle::make('notify'),
            TextInput::make('email')->required()->visibleWhen(['op' => 'eq', 'args' => [['field' => 'notify'], ['value' => true]]]),
        ]);

        $this->assertSame(['notify' => false], $form->accept(['notify' => false, 'email' => 'x@example.com'], $this->user));
        $this->assertErrors(['email' => ['The Email field is required.']], $form, ['notify' => true]);
    }

    public function test_a_field_visible_when_hides_takes_no_part_unless_it_says_what_to_write(): void
    {
        $company = ['op' => 'eq', 'args' => [['field' => 'type'], ['value' => 'company']]];
        $record = (object) ['id' => 1, 'type' => 'company', 'vat' => 'UA123', 'iban' => 'UA00'];
        $form = Form::make([
            Select::make('type')->options(['company' => 'Company', 'person' => 'Person']),
            TextInput::make('vat')->required()->visibleWhen($company),
            TextInput::make('iban')->visibleWhen($company)->whenHidden(fn (?object $saved) => $saved === null ? 'none' : null),
        ]);

        // `vat` stays as stored, its input ignored; `iban` is cleared on an update and set on a create.
        $this->assertSame(['type' => 'person', 'iban' => null], $form->validate(['type' => 'person', 'vat' => 'forged'], $record, $this->user));
        $this->assertSame(['type' => 'person', 'iban' => 'none'], $form->validateValues(['type' => 'person'], null, $this->user));
    }

    public function test_a_hidden_file_field_keeps_its_file_and_ignores_input(): void
    {
        $form = Form::make([
            Toggle::make('attached'),
            FileUpload::make('doc')->accept(['.pdf'])->visibleWhen(['op' => 'eq', 'args' => [['field' => 'attached'], ['value' => true]]]),
        ]);
        $record = (object) ['id' => 1, 'attached' => true, 'doc' => '/files/a.pdf'];

        // Unchecked input for it isn't written either: only a shown field's value is checked.
        $this->assertSame(['attached' => false], $form->validate(['attached' => false, 'doc' => ['upload' => 'forged']], $record, $this->user));
    }

    public function test_a_hidden_json_key_is_left_as_stored(): void
    {
        $form = Form::make([
            Select::make('type')->options(['google' => 'Google', 'smtp' => 'SMTP']),
            TextInput::make('options->client_id')->required()->visibleWhen(['op' => 'eq', 'args' => [['field' => 'type'], ['value' => 'google']]]),
        ]);
        $record = (object) ['id' => 1, 'type' => 'google', 'options' => ['client_id' => 'abc']];

        // Neither nulled (a key the JSON never had, or the one the user never saw go) nor taken from input.
        $this->assertSame(['type' => 'smtp'], $form->validate(['type' => 'smtp', 'options->client_id' => 'forged'], $record, $this->user));
    }

    public function test_a_parent_hidden_from_the_user_still_decides_what_shows(): void
    {
        $form = Form::make([
            Select::make('type')->options(['company' => 'Company', 'person' => 'Person'])->visible(fn () => false),
            TextInput::make('vat')->visibleWhen(['op' => 'eq', 'args' => [['field' => 'type'], ['value' => 'company']]]),
        ]);
        $record = (object) ['id' => 1, 'type' => 'company', 'vat' => 'UA1'];

        $this->assertSame(['vat' => 'UA2'], $form->for($this->user)->validate(['vat' => 'UA2'], $record, $this->user));
    }

    public function test_a_field_rechecked_for_a_change_it_reads_keeps_its_stored_value(): void
    {
        $shownWhenAttached = ['op' => 'eq', 'args' => [['field' => 'attached'], ['value' => true]]];
        $form = Form::make([
            Toggle::make('attached'),
            FileUpload::make('doc')->accept(['.pdf'])->visibleWhen($shownWhenAttached),
            TextInput::make('note')->required()->visibleWhen($shownWhenAttached),
        ]);

        // The stored file reads as its name, which is no upload: only whether it's required is asked of it.
        $this->assertSame(['attached' => true], $form->validate(['attached' => true], (object) ['id' => 1, 'attached' => true, 'doc' => '/files/a.pdf', 'note' => 'x'], $this->user));
        $this->expectValidationErrors(
            ['note' => ['The Note field is required.']],
            fn () => $form->validate(['attached' => true], (object) ['id' => 1, 'attached' => false, 'doc' => null, 'note' => null], $this->user),
        );
    }

    public function test_an_action_field_may_be_left_empty_unless_required(): void
    {
        $form = Form::make([Toggle::make('notify'), TextInput::make('note')->maxLength(5), Select::make('size')->options(['s' => 'S'])]);

        $this->assertSame(['notify' => null, 'note' => null, 'size' => null], $form->accept(['notify' => null, 'note' => null, 'size' => null], $this->user));
        $this->assertErrors(['note' => ['The Note field is required.']], Form::make([TextInput::make('note')->required()]), ['note' => null]);
    }

    public function test_a_select_compares_options_as_text_strictly(): void
    {
        $this->assertErrors(['size' => ['The selected Size is invalid.']], Form::make([Select::make('size')->options(['10' => 'Ten'])]), ['size' => '1e1']);
    }

    public function test_an_update_checks_only_the_fields_it_sends(): void
    {
        $form = Form::make([TextInput::make('name')->required(), NumberInput::make('qty')]);

        $this->assertSame(['qty' => 3], $form->validate(['qty' => 3], (object) ['id' => 1, 'name' => null, 'qty' => 1], $this->user));
    }

    public function test_a_create_requires_a_column_the_model_cannot_fill(): void
    {
        $this->records->nullable = ['name' => false];
        $form = Form::make([TextInput::make('name')]);

        $this->expectValidationErrors(['name' => ['The Name field is required.']], fn () => $form->validate([], (object) [], $this->user));
    }

    public function test_a_create_may_omit_a_key_that_is_no_column(): void
    {
        $this->records->nullable = ['name' => false];

        $this->assertSame([], Form::make([TextInput::make('nickname')])->validate([], (object) [], $this->user));
    }

    public function test_a_create_may_omit_a_nullable_column(): void
    {
        $this->records->nullable = ['name' => true];

        $this->assertSame([], Form::make([TextInput::make('name')])->validate([], (object) [], $this->user));
    }

    public function test_a_unique_field_refuses_a_value_another_record_has(): void
    {
        $this->records->taken = ['email' => ['taken@example.com']];
        $form = Form::make([TextInput::make('email')->unique()]);
        $record = (object) ['id' => 1, 'email' => 'old@example.com'];

        $this->assertSame(['email' => 'new@example.com'], $form->validate(['email' => 'new@example.com'], $record, $this->user));
        $this->expectValidationErrors(
            ['email' => ['The Email has already been taken.']],
            fn () => $form->validate(['email' => 'taken@example.com'], $record, $this->user),
        );
    }

    public function test_a_unique_field_of_an_action_checks_the_model_it_names(): void
    {
        $this->records->taken = ['email' => ['taken@example.com']];

        $this->assertErrors(['email' => ['The Email has already been taken.']], Form::make([TextInput::make('email')->unique('User')]), ['email' => 'taken@example.com']);
    }

    public function test_a_repeater_takes_a_list_of_rows(): void
    {
        $form = Form::make([Repeater::make('items')->fields([NumberInput::make('qty')])]);

        $this->assertErrors(['items' => ['The Items field must be a list of rows.']], $form, ['items' => ['qty' => 1]]);
    }

    public function test_a_repeater_row_error_is_keyed_by_row_and_field(): void
    {
        $form = Form::make([Repeater::make('items')->fields([NumberInput::make('qty')->min(1)])]);

        $this->assertErrors(['items.1.qty' => ['The Qty field must be at least 1.']], $form, ['items' => [['qty' => 2], ['qty' => 0]]]);
    }

    public function test_a_repeater_counts_its_rows(): void
    {
        $form = Form::make([Repeater::make('items')->fields([NumberInput::make('qty')])->minItems(2)]);

        $this->assertErrors(['items' => ['The Items field must have at least 2 items.']], $form, ['items' => [['qty' => 1]]]);
    }

    public function test_a_repeater_cleans_a_rich_editor_row_field(): void
    {
        $form = Form::make([Repeater::make('faq')->fields([TextInput::make('q'), RichEditor::make('a')])]);

        $stored = $form->toUpdate(['faq' => [['q' => 'Why?', 'a' => '<p>So<script>alert(1)</script></p>']]], [], $this->user);

        $this->assertSame([['q' => 'Why?', 'a' => '<p>So</p>']], $stored['faq']);
    }

    public function test_a_virtual_field_is_checked_but_never_written(): void
    {
        $form = Form::make([Select::make('type')->options(['a' => 'A'])->virtual(), TextInput::make('name')]);

        $this->assertSame(['name' => 'x'], $form->toUpdate(['type' => 'a', 'name' => 'x'], [], $this->user));
        $this->assertErrors(['type' => ['The selected Type is invalid.']], $form, ['type' => 'b']);
    }

    public function test_a_file_field_saves_an_upload_the_user_made(): void
    {
        $this->files->uploads = ['u1' => 'kabinet/uploads/u1.pdf'];
        $form = Form::make([FileUpload::make('doc')->accept(['.pdf'])]);

        $this->assertSame(['doc' => ['upload' => 'u1']], $form->validate(['doc' => ['upload' => 'u1']], (object) ['id' => 1], $this->user));
    }

    public function test_a_file_field_refuses_an_upload_that_is_not_available(): void
    {
        $form = Form::make([FileUpload::make('doc')->accept(['.pdf'])]);

        foreach ([['upload' => 'u2'], 'invoice.pdf', ['upload' => 'u2', 'path' => '/etc/passwd']] as $value) {
            $this->expectValidationErrors(
                ['doc' => [FileUpload::INVALID]],
                fn () => $form->validate(['doc' => $value], (object) ['id' => 1], $this->user),
            );
        }
    }

    public function test_a_file_field_without_a_record_takes_no_upload(): void
    {
        $this->files->uploads = ['u1' => 'kabinet/uploads/u1.pdf'];

        $this->assertErrors(['doc' => [FileUpload::INVALID]], Form::make([FileUpload::make('doc')->accept(['.pdf'])]), ['doc' => ['upload' => 'u1']]);
    }

    public function test_a_file_input_takes_only_a_file(): void
    {
        $this->assertErrors(['csv' => ['The Csv field must be a file.']], Form::make([FileInput::make('csv')]), ['csv' => 'a,b']);
    }

    public function test_a_file_input_takes_only_its_types(): void
    {
        $this->assertErrors(
            ['csv' => ['The Csv field must be a file of type: csv, xlsx.']],
            Form::make([FileInput::make('csv')->accept(['.CSV', '.xlsx'])]),
            ['csv' => self::file('data.txt', 10)],
        );
    }

    public function test_a_file_input_takes_up_to_10_mb_by_default(): void
    {
        $form = Form::make([FileInput::make('csv')]);

        $this->assertArrayHasKey('csv', $form->accept(['csv' => self::file('data.csv', FileUpload::MAX_SIZE)], $this->user));
        $this->assertErrors(
            ['csv' => ['The Csv field must not be greater than 10240 kilobytes.']],
            $form,
            ['csv' => self::file('data.csv', FileUpload::MAX_SIZE + 1)],
        );
    }

    public function test_a_file_input_takes_up_to_its_own_max_size(): void
    {
        $this->assertErrors(
            ['csv' => ['The Csv field must not be greater than 2 kilobytes.']],
            Form::make([FileInput::make('csv')->maxSize(2048)]),
            ['csv' => self::file('data.csv', 2049)],
        );
    }

    public function test_an_upload_must_arrive(): void
    {
        $field = FileUpload::make('doc')->accept(['.pdf']);

        $this->assertSame('The file field is required.', $field->refusal(null));
        $this->assertSame('The file field is required.', $field->refusal(new UploadedFile('a.pdf', '/tmp/a', 10, valid: false)));
    }

    public function test_an_upload_must_be_of_an_accepted_type_whatever_its_case(): void
    {
        $field = FileUpload::make('doc')->accept(['.pdf', '.TXT']);

        $this->assertNull($field->refusal(self::file('Notes.txt', 10)));
        $this->assertNull($field->refusal(self::file('scan.PDF', 10)));
        $this->assertSame('The file must be a file of type: .pdf, .TXT.', $field->refusal(self::file('run.exe', 10)));
    }

    public function test_an_upload_takes_up_to_10_mb_by_default(): void
    {
        $field = FileUpload::make('doc')->accept(['.pdf']);

        $this->assertNull($field->refusal(self::file('a.pdf', FileUpload::MAX_SIZE)));
        $this->assertSame('The file must not be greater than 10240 kilobytes.', $field->refusal(self::file('a.pdf', FileUpload::MAX_SIZE + 1)));
    }

    public function test_an_upload_takes_up_to_its_own_max_size(): void
    {
        $field = FileUpload::make('doc')->accept(['.pdf'])->maxSize(1024);

        $this->assertSame('The file must not be greater than 1 kilobytes.', $field->refusal(self::file('a.pdf', 1025)));
    }

    private static function file(string $name, int $size): UploadedFile
    {
        return new UploadedFile($name, '/tmp/upload', $size, valid: true);
    }

    /** `form` accepts `values` (as an action's form) only with `errors`. */
    public function test_a_form_rule_reads_every_value_once_the_fields_pass(): void
    {
        $form = Form::make([TextInput::make('title')->required(), Toggle::make('featured')])
            ->rule(fn (array $values, ?object $record) => $values['featured'] && ($values['title'] ?? '') === 'x' ? ['title' => 'A featured :attribute needs more.'] : [])
            ->rule(fn (array $values) => $values['featured'] ? ['featured' => ['Not today.', 'Nor tomorrow.']] : []);

        $this->assertErrors(['title' => ['The Title field is required.']], $form, ['featured' => true]);
        $this->assertErrors(['title' => ['A featured Title needs more.'], 'featured' => ['Not today.', 'Nor tomorrow.']], $form, ['title' => 'x', 'featured' => true]);
        $this->assertSame(['title' => 'x', 'featured' => false], $form->accept(['title' => 'x', 'featured' => false], $this->user));
    }

    public function test_a_form_rule_sees_the_record_with_the_update_on_top(): void
    {
        $seen = null;
        $form = Form::make([TextInput::make('title'), TextInput::make('code')])
            ->rule(function (array $values, ?object $record) use (&$seen) {
                $seen = [$values, $record?->id];

                return [];
            });
        $record = (object) ['id' => 4, 'title' => 'Old', 'code' => 'A'];

        $form->for($this->user)->validate(['code' => 'B'], $record, $this->user);
        $this->assertSame([['title' => 'Old', 'code' => 'B'], 4], $seen);
        $form->for($this->user)->validate(['title' => 'New', 'code' => 'C'], new \stdClass, $this->user);
        $this->assertSame([['title' => 'New', 'code' => 'C'], null], $seen);
    }

    public function test_a_create_through_a_relation_shows_its_keys_to_the_rules(): void
    {
        $form = Form::make([TextInput::make('url')])
            ->rule(fn (array $values) => ($values['url'] ?? null) === null && ($values['entity_type'] ?? null) === null ? ['url' => 'Needs a URL.'] : []);

        $this->expectValidationErrors(['url' => ['Needs a URL.']], fn () => $form->for($this->user)->toCreate([], null, $this->user));
        $joined = ['entity_type' => 'page', 'entity_id' => '7'];
        $this->assertSame($joined, $form->for($this->user)->toCreate([], null, $this->user, $joined));
    }

    public function test_unique_with_where_asks_among_the_rows_sharing_those_values(): void
    {
        $this->records->taken = ['code' => ['A1']];
        $form = Form::make([TextInput::make('type_id'), TextInput::make('code')->unique(where: ['type_id'])]);
        $record = (object) ['id' => 1, 'type_id' => '3', 'code' => 'A0'];

        $this->expectValidationErrors(['code' => ['The Code has already been taken.']], fn () => $form->validate(['code' => 'A1'], $record, $this->user));
        $this->assertSame(['type_id' => '3'], $this->records->takenWhere);
        // Moving the record to another type checks its code there.
        $this->records->takenWhere = null;
        $form->validate(['type_id' => '5'], (object) ['id' => 1, 'type_id' => '3', 'code' => 'B'], $this->user);
        $this->assertSame(['type_id' => '5'], $this->records->takenWhere);
    }

    private function assertErrors(array $errors, Form $form, array $values): void
    {
        $this->expectValidationErrors($errors, fn () => $form->accept($values, $this->user));
    }

    private function expectValidationErrors(array $errors, \Closure $check): void
    {
        try {
            $check();
            $this->fail('No validation error.');
        } catch (ValidationError $error) {
            $this->assertSame($errors, $error->errors());
        }
    }
}
