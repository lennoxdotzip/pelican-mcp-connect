<?php

namespace Lennoxdotzip\McpConnect\Integrations;

use App\Enums\SubuserPermission;
use App\Facades\Activity;
use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use Closure;
use FreshDoktor\MinecraftResourcePack\Exceptions\InvalidResourcePackException;
use FreshDoktor\MinecraftResourcePack\Exceptions\ResourcePackException;
use FreshDoktor\MinecraftResourcePack\Models\ResourcePack;
use FreshDoktor\MinecraftResourcePack\Services\ResourcePackService;
use FreshDoktor\MinecraftResourcePack\Services\ServerPropertiesService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Lennoxdotzip\McpConnect\Mcp\Param;
use Lennoxdotzip\McpConnect\Mcp\Tool;
use Lennoxdotzip\McpConnect\Mcp\ToolContext;
use Lennoxdotzip\McpConnect\Mcp\ToolError;
use Lennoxdotzip\McpConnect\Panel\Daemon;
use Lennoxdotzip\McpConnect\Tools\FileTools;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * Tools for the plugin "Minecraft Resourcepack Provider", if it is installed and enabled:
 * https://github.com/FreshDoktor/Pelican-RessourcePack-Provider
 *
 * That plugin has no API, so this calls its services and makes the same checks as its page:
 * a Minecraft server, no conflict state, and the user's file permissions.
 */
final class ResourcePackTools
{
    public const string PLUGIN = 'minecraft-resourcepack-provider';

    private const int DOWNLOAD_SECONDS = 120;

    private const int MAX_PROMPT = 255;

    /** The panel only registers the classes and routes of enabled plugins. */
    public static function isAvailable(): bool
    {
        return class_exists(ResourcePackService::class) && class_exists(ServerPropertiesService::class) && Route::has('minecraft-resource-pack.download');
    }

    /** @return list<Tool> */
    public static function tools(): array
    {
        if (!self::isAvailable()) {
            return [];
        }

        $required = Param::boolean('Whether players have to accept the pack to play. Keeps the current value by default.')->optional();
        $prompt = Param::string('Text shown to players when they are asked, at most ' . self::MAX_PROMPT . ' characters. Keeps the current text by default, "" removes it.')->optional();

        return [
            new Tool(
                'get_resource_pack',
                'Show resource pack',
                'The Minecraft resource pack the panel hosts for a server (download URL, SHA-1, pack format) and whether server.properties uses it.',
                'files:read',
                ['server' => Param::server()],
                self::show(...),
            ),
            new Tool(
                'upload_resource_pack',
                'Upload resource pack',
                'Hosts a resource pack on the panel, replaces the current one and enters it in server.properties. The source is a .zip in the files of the server: '
                    . 'send a local file there with get_upload_url, fetch one with download_from_url, or pack a directory with compress_files. pack.mcmeta must be at the top level of the zip. '
                    . 'Players get the new pack after the server was restarted.',
                'files:write',
                [
                    'server' => Param::server(),
                    'path' => Param::string('The .zip on the server, e.g. /my-pack.zip. It is copied, so it can be deleted afterwards.'),
                    'apply' => Param::boolean('Enter the pack in server.properties, true by default.')->optional(),
                    'required' => $required,
                    'prompt' => $prompt,
                ],
                self::upload(...),
                destructive: true,
            ),
            new Tool(
                'apply_resource_pack',
                'Use resource pack',
                'Enters the hosted resource pack in server.properties, or changes whether it is required and what players are told. Applies after a restart.',
                'files:write',
                ['server' => Param::server(), 'required' => $required, 'prompt' => $prompt],
                function (ToolContext $context, array $args): string {
                    $server = self::server($context, $args['server'], SubuserPermission::FileUpdate);
                    self::apply($server, self::pack($server), $args);

                    return 'Entered the resource pack in server.properties. It applies after a restart.';
                },
                destructive: true,
            ),
            new Tool(
                'unapply_resource_pack',
                'Stop using resource pack',
                'Removes the resource pack from server.properties. The panel keeps the file. Applies after a restart.',
                'files:write',
                ['server' => Param::server()],
                function (ToolContext $context, array $args): string {
                    self::unapply(self::server($context, $args['server'], SubuserPermission::FileUpdate));

                    return 'Removed the resource pack from server.properties. It applies after a restart.';
                },
                destructive: true,
            ),
            new Tool(
                'delete_resource_pack',
                'Delete resource pack',
                'Deletes the hosted resource pack for good and removes it from server.properties.',
                'files:write',
                ['server' => Param::server()],
                self::delete(...),
                destructive: true,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private static function show(ToolContext $context, array $args): array
    {
        $server = self::server($context, $args['server'], SubuserPermission::FileRead);
        $service = self::service();
        $pack = $service->find($server);
        $properties = self::properties($server);

        return [
            'pack' => $pack === null ? null : [
                'file_name' => $pack->file_name,
                'size' => $service->formatBytes($pack->size),
                'pack_format' => $pack->pack_format,
                'description' => $pack->description,
                'download_url' => $service->downloadUrl($pack),
                'sha1' => $pack->sha1,
                'id' => $pack->pack_uuid,
                'uploaded_at' => $pack->created_at->toIso8601String(),
                'uploaded_by' => $pack->uploader?->username,
            ],
            'server_properties' => [
                'status' => match ($service->status($pack, $properties)) {
                    ResourcePackService::STATUS_APPLIED => 'uses this pack',
                    ResourcePackService::STATUS_OUTDATED => 'outdated, call apply_resource_pack',
                    ResourcePackService::STATUS_OTHER => 'uses a different pack',
                    ResourcePackService::STATUS_MISSING => 'server.properties does not exist yet',
                    default => 'no resource pack entered',
                },
                'required' => self::isRequired($properties),
                'prompt' => $service->promptText($properties[ResourcePackService::KEY_PROMPT] ?? null),
            ],
            'max_size' => $service->formatBytes($service->configuredMaxBytes()),
            'problem' => $service->publicUrlProblem(),
        ];
    }

    /** @param  array<string, mixed>  $args */
    private static function upload(ToolContext $context, array $args): string
    {
        $apply = $args['apply'] ?? true;
        $server = self::server($context, $args['server'], SubuserPermission::FileCreate, SubuserPermission::FileReadContent, ...($apply ? [SubuserPermission::FileUpdate] : []));
        $path = FileTools::path($args['path']);
        self::checkPrompt($args);

        $service = self::service();
        // PHP removes the file when the handle is closed, at the latest at the end of this method.
        $handle = tmpfile() ?: throw new ToolError('The panel could not create a temporary file.');
        $file = stream_get_meta_data($handle)['uri'] ?? throw new ToolError('The panel could not create a temporary file.');

        self::download($server, $path, $file, $service->configuredMaxBytes());

        $result = self::attempt($server, fn () => $service->store($server, new UploadedFile($file, basename($path), 'application/zip', test: true), $context->user));
        fclose($handle);

        $pack = $result['pack'];

        Activity::event($result['replaced'] !== null ? 'server:resource-pack.replace' : 'server:resource-pack.upload')
            ->subject($server)
            ->property(array_filter([
                'name' => $pack->file_name,
                'old' => $result['replaced'],
                'size' => $service->formatBytes($pack->size),
                'sha1' => $pack->sha1,
            ], fn (mixed $value) => $value !== null))
            ->log();

        $lines = ["The panel hosts $pack->file_name now: " . $service->downloadUrl($pack) . " (SHA-1 $pack->sha1)."];

        if ($apply) {
            try {
                self::apply($server, $pack, $args);
                $lines[] = 'It is entered in server.properties and applies after a restart.';
            } catch (ToolError $error) {
                // The old address stopped working with the upload, so this must not go unnoticed.
                throw new ToolError($lines[0] . ' But it could not be entered in server.properties, call apply_resource_pack again: ' . $error->getMessage());
            }
        } else {
            $lines[] = 'server.properties was not changed. If it uses the previous pack, players cannot load it anymore until apply_resource_pack is called.';
        }

        return implode("\n", [...$lines, ...array_map(fn (string $warning) => "Warning: $warning", $result['warnings']), ...array_filter([$service->publicUrlProblem()])]);
    }

    /** @param  array<string, mixed>  $args */
    private static function delete(ToolContext $context, array $args): string
    {
        $server = self::server($context, $args['server'], SubuserPermission::FileDelete);
        $pack = self::pack($server);
        $isUsed = in_array(self::service()->status($pack, self::properties($server)), [ResourcePackService::STATUS_APPLIED, ResourcePackService::STATUS_OUTDATED], true);

        // First, so that players are never sent to an address that no longer exists.
        if ($isUsed && $context->user->can(SubuserPermission::FileUpdate, $server)) {
            self::unapply($server);
            $isUsed = false;
        }

        self::attempt($server, fn () => self::service()->delete($pack));

        Activity::event('server:resource-pack.delete')->subject($server)->property('name', $pack->file_name)->log();

        return "Deleted $pack->file_name." . ($isUsed ? ' server.properties still points to it, because the user may not change files.' : '');
    }

    /** @param  array<string, mixed>  $args */
    private static function apply(Server $server, ResourcePack $pack, array $args): void
    {
        self::checkPrompt($args);

        $service = self::service();
        $current = isset($args['required'], $args['prompt']) ? null : self::properties($server);
        $required = $args['required'] ?? self::isRequired($current);
        $prompt = $args['prompt'] ?? $service->promptText($current[ResourcePackService::KEY_PROMPT] ?? null);

        self::attempt($server, fn () => $service->apply($pack, $required, $prompt));

        Activity::event('server:resource-pack.apply')
            ->subject($server)
            ->property(['name' => $pack->file_name, 'sha1' => $pack->sha1, 'required' => $required ? 'true' : 'false'])
            ->log();
    }

    private static function unapply(Server $server): void
    {
        self::attempt($server, fn () => self::service()->unapply($server));

        Activity::event('server:resource-pack.unapply')->subject($server)->log();
    }

    /** Saves a file of the server without holding it in memory. */
    private static function download(Server $server, string $path, string $target, int $maxBytes): void
    {
        $tooLarge = false;
        $check = function (int $bytes) use ($maxBytes, &$tooLarge): void {
            if ($bytes > $maxBytes) {
                $tooLarge = true;

                throw new RuntimeException('The file is too large.');
            }
        };

        try {
            Daemon::call($server, fn () => resolve(DaemonFileRepository::class)->setServer($server)->getHttpClient()
                ->timeout(self::DOWNLOAD_SECONDS)
                ->withOptions([
                    'sink' => $target,
                    'on_headers' => fn (ResponseInterface $response) => $check((int) $response->getHeaderLine('Content-Length')),
                    'progress' => fn ($total, int $downloaded) => $check($downloaded),
                ])
                ->get("/api/servers/$server->uuid/files/contents", ['file' => "/$path"])
                ->throw());
        } catch (ToolError|RuntimeException $exception) {
            throw $tooLarge
                ? new ToolError('The file is larger than the ' . self::service()->formatBytes($maxBytes) . ' this panel allows for resource packs.')
                : ($exception instanceof ToolError ? $exception : new ToolError('The file could not be loaded from the node.'));
        }
    }

    /** The same rules as on the page of the plugin. */
    private static function server(ToolContext $context, string $reference, SubuserPermission ...$permissions): Server
    {
        $server = $context->server($reference);

        foreach ($permissions as $permission) {
            if (!$context->user->can($permission, $server)) {
                throw new ToolError("The user lacks the permission \"$permission->value\" on this server.");
            }
        }

        if (!in_array('minecraft', $server->egg->tags ?? [], true) && !in_array('eula', $server->egg->features ?? [], true)) {
            throw new ToolError('This is not a Minecraft server.');
        }

        return $server;
    }

    private static function pack(Server $server): ResourcePack
    {
        return self::service()->find($server) ?? throw new ToolError('The panel hosts no resource pack for this server. Use upload_resource_pack.');
    }

    /** @return array<string, string>|null */
    private static function properties(Server $server): ?array
    {
        return self::attempt($server, fn () => resolve(ServerPropertiesService::class)->read($server));
    }

    /** @param  array<string, string>|null  $properties */
    private static function isRequired(?array $properties): bool
    {
        return filter_var($properties[ResourcePackService::KEY_REQUIRED] ?? 'false', FILTER_VALIDATE_BOOLEAN);
    }

    /** @param  array<string, mixed>  $args */
    private static function checkPrompt(array $args): void
    {
        if (mb_strlen($args['prompt'] ?? '') > self::MAX_PROMPT) {
            throw new ToolError('The prompt may have at most ' . self::MAX_PROMPT . ' characters.');
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $call
     * @return T
     */
    private static function attempt(Server $server, Closure $call): mixed
    {
        try {
            return Daemon::call($server, $call);
        } catch (InvalidResourcePackException $exception) {
            throw new ToolError("This is not a valid resource pack:\n- " . implode("\n- ", $exception->errors));
        } catch (ResourcePackException $exception) {
            throw new ToolError($exception->getMessage());
        } catch (LockTimeoutException) {
            throw new ToolError('Someone else is changing the resource pack right now. Try again.');
        }
    }

    private static function service(): ResourcePackService
    {
        return resolve(ResourcePackService::class);
    }
}
