<?php

namespace LennoxDotZip\McpConnect\Filament\Pages;

use App\Enums\TablerIcon;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SimplePage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use LennoxDotZip\McpConnect\Access\Gatekeeper;
use LennoxDotZip\McpConnect\Access\Scopes;
use LennoxDotZip\McpConnect\Access\Settings;
use LennoxDotZip\McpConnect\Filament\AccessForm;
use LennoxDotZip\McpConnect\Filament\ProfileTab;
use LennoxDotZip\McpConnect\Models\Connection;
use LennoxDotZip\McpConnect\OAuth\AuthorizationRequest;
use LennoxDotZip\McpConnect\OAuth\ClientRegistry;
use LennoxDotZip\McpConnect\OAuth\OAuthException;
use LennoxDotZip\McpConnect\OAuth\RedirectUri;
use LennoxDotZip\McpConnect\OAuth\TokenService;
use Livewire\Attributes\Locked;

/**
 * "Claude Code wants to access your account." The page that opens in the browser when an
 * application signs in.
 *
 * @property-read Schema $form
 */
final class Authorize extends SimplePage
{
    private const string LANG = 'mcp-connect::authorize.';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, string> */
    #[Locked]
    public array $query = [];

    #[Locked]
    public ?string $problem = null;

    #[Locked]
    public bool $done = false;

    #[Locked]
    public string $clientName = '';

    #[Locked]
    public string $target = '';

    #[Locked]
    public bool $isLocal = false;

    #[Locked]
    public ?string $verifiedDomain = null;

    public function mount(ClientRegistry $clients): void
    {
        $user = self::currentUser();

        if (!Gatekeeper::canUse($user)) {
            $this->problem = trans(self::LANG . 'not_allowed');

            return;
        }

        // Loading the metadata of a client makes the panel open a connection to another server.
        if (!RateLimiter::attempt("mcp-connect:authorize:$user->id", 30, fn () => true)) {
            $this->problem = trans(self::LANG . 'too_many');

            return;
        }

        $this->query = array_filter(request()->query(), is_string(...));

        try {
            $request = AuthorizationRequest::parse($this->query, $clients);
        } catch (OAuthException $exception) {
            $this->problem = $exception->getMessage();

            return;
        }

        $this->clientName = $request->client->name;
        $this->target = RedirectUri::display($request->redirectUri);
        $this->isLocal = RedirectUri::isLoopback($request->redirectUri);
        $this->verifiedDomain = $request->client->isVerifiedByDomain() ? (string) parse_url($request->client->identifier, PHP_URL_HOST) : null;

        // Applications usually ask for everything there is, so more than managing needs a click.
        $scopes = $request->scopes->isEmpty() ? Scopes::presetManage() : $request->scopes->intersect(Scopes::presetManage());

        $this->form->fill(['name' => $this->clientName, ...AccessForm::state($user, $scopes)]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            TextInput::make('name')
                ->label(trans(self::LANG . 'name'))
                ->helperText(trans(self::LANG . 'name_help'))
                ->maxLength(60)
                ->required(),
            ...AccessForm::schema(self::currentUser()),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        if ($this->problem !== null) {
            return $schema->components([
                Callout::make(trans(self::LANG . 'problem'))->description($this->problem)->danger(),
            ]);
        }

        if ($this->done) {
            return $schema->components([
                Callout::make(trans(self::LANG . 'done'))->description(trans(self::LANG . 'done_help'))->success(),
            ]);
        }

        return $schema->components([
            Text::make(trans(self::LANG . 'signed_in_as', ['user' => self::currentUser()->username])),
            $this->origin(),
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('approve')
                ->footer([
                    Actions::make([
                        // "exclude_": otherwise the panel turns them into icons for users who chose that style.
                        Action::make('exclude_approve')->label(trans(self::LANG . 'approve'))->icon(TablerIcon::Check)->submit('approve'),
                        Action::make('exclude_deny')->label(trans(self::LANG . 'deny'))->icon(TablerIcon::X)->color('gray')->action('deny'),
                    ])->fullWidth()->key('form-actions'),
                ]),
        ]);
    }

    /** Who is asking. The name is chosen by the application, so it proves nothing. */
    private function origin(): Callout
    {
        return match (true) {
            $this->isLocal => Callout::make(trans(self::LANG . 'local'))->description(trans(self::LANG . 'local_help'))->info(),
            $this->verifiedDomain !== null => Callout::make(trans(self::LANG . 'verified', ['domain' => $this->verifiedDomain]))->description(trans(self::LANG . 'target', ['target' => $this->target]))->info(),
            default => Callout::make(trans(self::LANG . 'unverified'))->description(trans(self::LANG . 'target', ['target' => $this->target]) . ' ' . trans(self::LANG . 'unverified_help'))->warning(),
        };
    }

    public function approve(ClientRegistry $clients, TokenService $tokens): void
    {
        $user = self::currentUser();

        if ($this->problem !== null || $this->done || !Gatekeeper::canUse($user)) {
            return;
        }

        $data = $this->form->getState();

        try {
            $request = AuthorizationRequest::parse($this->query, $clients);
        } catch (OAuthException $exception) {
            $this->problem = $exception->getMessage();

            return;
        }

        $code = DB::transaction(function () use ($user, $data, $request, $tokens) {
            $connection = Connection::query()->create([
                'user_id' => $user->id,
                'client_id' => $request->client->id,
                'name' => $data['name'],
                ...AccessForm::result($user, $data),
            ]);
            ProfileTab::log('user:mcp.connection-create', $user, $connection);

            return $tokens->issueCode($connection, $request);
        });

        $this->respond($request, ['code' => $code]);
    }

    public function deny(ClientRegistry $clients): void
    {
        if ($this->problem !== null || $this->done) {
            return;
        }

        try {
            $this->respond(AuthorizationRequest::parse($this->query, $clients), ['error' => 'access_denied']);
        } catch (OAuthException $exception) {
            $this->problem = $exception->getMessage();
        }
    }

    /** @param  array<string, string>  $answer */
    private function respond(AuthorizationRequest $request, array $answer): void
    {
        // Links to desktop apps leave this page open, so it has to say that it is finished.
        $this->done = true;

        $this->redirect(RedirectUri::append($request->redirectUri, [
            ...$answer,
            'state' => $request->state,
            'iss' => Settings::endpoint(),
        ]));
    }

    public function getTitle(): string
    {
        return trans(self::LANG . 'title');
    }

    public function getHeading(): string
    {
        return $this->clientName === '' ? trans(self::LANG . 'title') : trans(self::LANG . 'heading', ['client' => $this->clientName]);
    }

    public function getMaxWidth(): Width
    {
        return Width::TwoExtraLarge;
    }

    private static function currentUser(): User
    {
        return user() ?? abort(401);
    }
}
