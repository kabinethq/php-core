<?php

namespace Kabinet\Tests\Form;

use Kabinet\Form\CheckboxList;
use Kabinet\Form\Form;
use Kabinet\Form\Password;
use Kabinet\Form\TextInput;
use Kabinet\Tests\TestCase;
use Kabinet\Validation\ValidationError;

/** `CheckboxList` and `Password`: their schema, what they show and what they take. */
final class ChoiceFieldsTest extends TestCase
{
    private function permissions(): CheckboxList
    {
        return CheckboxList::make('permissions')->options(fn () => [
            ['value' => 'orders.view', 'label' => 'View', 'group' => 'Orders'],
            ['value' => 'orders.update', 'label' => 'Update', 'group' => 'Orders'],
            ['value' => 'pages.reports', 'label' => 'Reports'],
        ]);
    }

    public function test_a_checkbox_list_carries_its_options_with_their_groups(): void
    {
        $this->assertSame(['key' => 'permissions', 'component' => 'CheckboxList', 'props' => ['label' => 'Permissions', 'options' => [
            ['value' => 'orders.view', 'label' => 'View', 'group' => 'Orders'],
            ['value' => 'orders.update', 'label' => 'Update', 'group' => 'Orders'],
            ['value' => 'pages.reports', 'label' => 'Reports'],
        ]]], $this->permissions()->schema('roles'));
        $this->assertSame([['value' => '1', 'label' => 'Admin']], CheckboxList::make('roles')->options([1 => 'Admin'])->schema('users')['props']['options']);
    }

    public function test_a_checkbox_list_takes_a_list_of_its_options_each_once(): void
    {
        $form = Form::make([$this->permissions()]);

        $this->assertSame(['permissions' => ['pages.reports', 'orders.view']], $form->accept(['permissions' => ['pages.reports', 'orders.view']], $this->user));
        $this->assertSame(['permissions' => []], $form->accept(['permissions' => []], $this->user));
        foreach ([['orders.fly'], ['orders.view', 'orders.view'], 'orders.view', ['a' => 'orders.view'], [1]] as $wrong) {
            $this->assertRejected(['permissions' => ['The Permissions field must be a list of the options.']], $form, ['permissions' => $wrong]);
        }
    }

    public function test_a_checkbox_list_shows_none_ticked_for_null(): void
    {
        $this->assertSame([], $this->permissions()->present(null));
        $this->assertSame(['1', '2'], $this->permissions()->present([1, 2]));
    }

    public function test_a_checkbox_list_reads_a_json_column_and_stores_ticks_in_the_options_order(): void
    {
        $this->assertSame(['orders.view'], $this->permissions()->present('["orders.view"]'));
        $this->assertSame(['orders.view', 'pages.reports'], $this->permissions()->fromCell('["orders.view","pages.reports"]'));

        $role = (object) ['id' => 1, 'permissions' => []];
        $written = Form::make([$this->permissions()])->toUpdate(['permissions' => ['pages.reports', 'orders.view']], $role, $this->user);
        $this->assertSame(['permissions' => ['orders.view', 'pages.reports']], $written);
    }

    public function test_an_empty_password_keeps_the_stored_one(): void
    {
        $form = Form::make([TextInput::make('name'), Password::make('password')]);
        $admin = (object) ['id' => 1, 'name' => 'Ann', 'password' => '$2y$10$hash'];

        $this->assertSame(['name' => 'Anna'], $form->toUpdate(['name' => 'Anna', 'password' => null], $admin, $this->user), 'the password is not written');
    }

    public function test_a_create_still_requires_a_required_password(): void
    {
        $this->expectException(ValidationError::class);

        Form::make([Password::make('password')->required()])->toCreate(['password' => null], (object) [], $this->user);
    }

    public function test_a_password_never_shows_the_stored_one(): void
    {
        $this->assertNull(Password::make('password')->present('$2y$10$hash'));
        $this->assertSame(['key' => 'password', 'component' => 'Password', 'props' => ['label' => 'Password']], Password::make('password')->schema('admins'));
    }

    public function test_a_password_is_at_least_8_characters_or_left_blank(): void
    {
        $form = Form::make([Password::make('password')]);

        $this->assertSame(['password' => 'ünïcödé'.'!'], $form->accept(['password' => 'ünïcödé!'], $this->user));
        $this->assertSame(['password' => null], $form->accept(['password' => null], $this->user));
        $this->assertRejected(['password' => ['The Password field must be at least 8 characters.']], $form, ['password' => 'short']);
        $this->assertRejected(['password' => ['The Password field must be at least 8 characters.']], $form, ['password' => 12345678]);
    }

    public function test_a_secret_may_be_shorter_and_span_lines(): void
    {
        $token = Password::make('options->token')->minLength(0);
        $this->assertSame(['options->token' => 'abc'], Form::make([$token])->accept(['options->token' => 'abc'], $this->user));
        $this->assertSame(['minLength' => 0], array_intersect_key($token->schema('services')['props'], ['minLength' => 1]));

        $form = Form::make([Password::make('pin')->minLength(4)]);
        $this->assertRejected(['pin' => ['The Pin field must be at least 4 characters.']], $form, ['pin' => '123']);

        $key = Password::make('options->signing_key')->multiline();
        $this->assertTrue($key->schema('services')['props']['multiline']);
        $pem = "-----BEGIN PRIVATE KEY-----\nMIIB\n-----END PRIVATE KEY-----";
        $this->assertSame(['options->signing_key' => $pem], Form::make([$key])->accept(['options->signing_key' => $pem], $this->user));
    }

    public function test_a_subclass_is_the_component_it_extends(): void
    {
        $permissions = new class('permissions') extends CheckboxList {};

        $this->assertSame('CheckboxList', $permissions->schema('roles')['component']);
    }

    private function assertRejected(array $errors, Form $form, array $data): void
    {
        try {
            $form->accept($data, $this->user);
            $this->fail('No validation error.');
        } catch (ValidationError $error) {
            $this->assertSame($errors, $error->errors());
        }
    }
}
