<?php

namespace Kabinet\Tests\Http;

use Kabinet\Action;
use Kabinet\Backend;
use Kabinet\Form\FileInput;
use Kabinet\Form\Form;
use Kabinet\Form\TextInput;
use Kabinet\Form\Toggle;
use Kabinet\Http\Api;
use Kabinet\Http\HttpError;
use Kabinet\Http\Request;
use Kabinet\Http\Response;
use Kabinet\Kabinet;
use Kabinet\Ports\Access;
use Kabinet\Resource;
use Kabinet\Table\SelectFilter;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;
use Kabinet\Tests\Fixtures\Status;
use Kabinet\Tests\TestCase;
use Kabinet\Validation\ValidationError;
use Throwable;

/** A standalone action has no record to check: its ability is checked on the model, and an upload reaches its handler as a path. */
final class StandaloneActionTest extends TestCase
{
    public function test_a_standalone_action_needs_its_ability_on_the_model(): void
    {
        Backend::wrapAccess(fn (Access $access) => new DenyingAccess($access, 'import'));
        $reports = new Reports;

        $this->assertSame(['announce', 'summarize'], array_map(fn (Action $action) => $action->name, $reports->actionsFor($this->user)));
        $this->expectExceptionObject(new HttpError(403));
        $reports->action('import', [Action::STANDALONE], $this->user);
    }

    public function test_an_upload_reaches_the_handler_as_its_path_and_the_query_is_read(): void
    {
        Reports::$ran = null;
        $this->files->uploads = ['u1' => 'kabinet/uploads/u1.csv'];

        $this->import(['values' => ['file' => ['upload' => 'u1'], 'notify' => true]]);
        $this->assertSame(['file' => 'kabinet/uploads/u1.csv', 'notify' => true], Reports::$ran);

        // The list's query is read: a bad filter is refused before anything runs.
        $this->expectException(ValidationError::class);
        $this->import(['values' => ['file' => ['upload' => 'u1']], 'query' => 'filter[status]=gone']);
    }

    public function test_a_form_action_takes_the_unsaved_values_and_fills_the_form_with_its_own(): void
    {
        $this->assertSame(['fills' => true], array_intersect_key((new Reports)->action('summarize', [Action::STANDALONE], $this->user)->schema('reports', $this->user), ['fills' => 0]));

        $response = $this->act('summarize', ['values' => ['name' => 'Q4', 'draft' => 'unsaved']]);

        $this->assertSame(['effect' => ['type' => 'fill', 'values' => ['summary' => 'Q4: unsaved']]], json_decode(json_encode($response->data), true));
    }

    private function import(array $body): void
    {
        $this->act('import', $body);
    }

    private function act(string $action, array $body): Response
    {
        return (new Api((new Kabinet)->resource(Reports::class)))
            ->resourceAction(new Request($this->user, input: $body, content: json_encode($body)), 'reports', $action);
    }
}

final class Reports extends Resource
{
    public const MODEL = 'Report';

    public const NAME = 'reports';

    public const LABEL = 'Reports';

    public static ?array $ran = null;

    public function form(): Form
    {
        return Form::make([TextInput::make('name')]);
    }

    public function table(): Table
    {
        return Table::make()->columns([TextColumn::make('name')])->filters([SelectFilter::make('status')->options(Status::class)]);
    }

    public function actions(): array
    {
        return [
            Action::standalone('import', fn ($user, $records, array $values) => self::$ran = $values)->ability('import')
                ->field(FileInput::make('file')->required())->field(Toggle::make('notify')),
            Action::standalone('announce', fn () => null),
            Action::form('summarize', fn ($user, array $values) => ['summary' => $values['name'].': '.$values['draft']]),
        ];
    }
}

/** The policy, with `ability` refused on every model. */
final class DenyingAccess implements Access
{
    public function __construct(private readonly Access $policies, private readonly string $ability) {}

    public function allows(object $user, string $ability, string|object $subject): bool
    {
        return $ability !== $this->ability && $this->policies->allows($user, $ability, $subject);
    }

    public function denial(object $user, string $ability, object $record): ?string
    {
        return $this->policies->denial($user, $ability, $record);
    }

    public function scope(object $user, object $query): object
    {
        return $this->policies->scope($user, $query);
    }

    public function id(object $user): string
    {
        return $this->policies->id($user);
    }

    public function refusal(Throwable $failure): ?HttpError
    {
        return $this->policies->refusal($failure);
    }
}
