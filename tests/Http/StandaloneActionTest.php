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
use Kabinet\Http\UploadedFile;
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

/** A standalone action has no record to check: its ability is checked on the model, and a multipart command reads as JSON does. */
final class StandaloneActionTest extends TestCase
{
    public function test_a_standalone_action_needs_its_ability_on_the_model(): void
    {
        Backend::wrapAccess(fn (Access $access) => new DenyingAccess($access, 'import'));
        $reports = new Reports;

        $this->assertSame(['announce'], array_map(fn (Action $action) => $action->name, $reports->actionsFor($this->user)));
        $this->expectExceptionObject(new HttpError(403));
        $reports->action('import', [Action::STANDALONE], $this->user);
    }

    public function test_a_multipart_command_keeps_its_query_and_its_values_types(): void
    {
        Reports::$ran = null;
        $file = new UploadedFile('data.csv', '/tmp/upload', 10, valid: true);

        $this->import(['file' => $file, 'notify' => 'true']);
        $this->assertSame(['file' => $file, 'notify' => true], Reports::$ran);

        // The list's query is read: a bad filter is refused before anything runs.
        $this->expectException(ValidationError::class);
        $this->import(['file' => $file, 'query' => 'filter[status]=gone']);
    }

    private function import(array $parts): void
    {
        (new Api((new Kabinet)->resource(Reports::class)))
            ->resourceAction(new Request($this->user, input: $parts, multipart: true), 'reports', 'import');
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
