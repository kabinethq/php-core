<?php

namespace Kabinet\Tests\Http;

use Kabinet\Http\Api;
use Kabinet\Http\HttpError;
use Kabinet\Http\Request;
use Kabinet\Kabinet;
use Kabinet\Tests\Fixtures\Products;
use Kabinet\Tests\TestCase;
use Kabinet\Validation\ValidationError;

/** A bulk command's body is checked before any record is read or any action runs. */
final class BulkInputTest extends TestCase
{
    public function test_ids_are_required(): void
    {
        $this->assertRefused(['ids' => ['The ids field is required.']], []);
        $this->assertRefused(['ids' => ['The ids field is required.']], ['ids' => []]);
    }

    public function test_ids_are_a_list(): void
    {
        $this->assertRefused(['ids' => ['The ids field must be a list.']], ['ids' => '1']);
        $this->assertRefused(['ids' => ['The ids field must be a list.']], ['ids' => ['a' => '1']]);
    }

    public function test_each_id_is_a_string(): void
    {
        $this->assertRefused(['ids.1' => ['The ids.1 field must be a string.'], 'ids.2' => ['The ids.2 field must be a string.']], ['ids' => ['1', 2, null]]);
    }

    public function test_ids_are_at_most_the_bulk_limit(): void
    {
        $ids = array_fill(0, Api::BULK_LIMIT + 1, 1);

        // One message for the list, not one per item.
        $this->assertRefused(['ids' => ['The ids field must not have more than 1000 items.']], ['ids' => $ids]);
    }

    public function test_all_over_the_bulk_limit_is_refused_when_the_action_runs_in_the_request(): void
    {
        $this->queries->count = Api::BULK_LIMIT + 1;

        $this->assertRefused(
            ['all' => ['Too many records for one request: at most 1000. Narrow the list, or make the action queued.']],
            ['all' => true, 'query' => 'search=desk'],
        );
    }

    public function test_a_query_that_is_not_text_is_refused(): void
    {
        $this->assertRefused(['query' => ['The query field must be a string.']], ['all' => true, 'query' => ['search' => 'desk']]);
    }

    public function test_values_are_an_object(): void
    {
        $this->assertRefused(['body' => ['The values must be an object.']], ['ids' => ['1'], 'values' => ['a', 'b']]);
    }

    public function test_a_body_that_is_not_an_object_is_refused(): void
    {
        $this->expectRefusal(['input' => ['The input field must be an array.']], new Request($this->user, input: [], content: '[1]'));
    }

    public function test_bad_json_is_a_400(): void
    {
        try {
            $this->bulk(new Request($this->user, content: '{'));
            $this->fail('Bad JSON passed.');
        } catch (HttpError $error) {
            $this->assertSame(400, $error->status);
            $this->assertStringStartsWith('Invalid JSON body: ', $error->getMessage());
        }
    }

    /** The bulk action `archive` of `products` refuses `body` with `errors`. */
    private function assertRefused(array $errors, array $body): void
    {
        $this->expectRefusal($errors, new Request($this->user, input: $body, content: $body === [] ? '{}' : json_encode($body)));
    }

    private function expectRefusal(array $errors, Request $request): void
    {
        try {
            $this->bulk($request);
            $this->fail('The command passed.');
        } catch (ValidationError $error) {
            $this->assertSame($errors, $error->errors());
        }
    }

    private function bulk(Request $request): void
    {
        (new Api((new Kabinet)->resource(Products::class)))->resourceAction($request, 'products', 'archive');
    }
}
