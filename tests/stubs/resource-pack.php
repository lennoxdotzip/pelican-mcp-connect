<?php

/**
 * Signatures of the plugin "Minecraft Resourcepack Provider" that ResourcePackTools uses, for PHPStan only.
 */

namespace FreshDoktor\MinecraftResourcePack\Exceptions {
    class ResourcePackException extends \Exception {}

    class InvalidResourcePackException extends ResourcePackException
    {
        /** @var array<int, string> */
        public readonly array $errors;
    }
}

namespace FreshDoktor\MinecraftResourcePack\Models {
    use App\Models\User;
    use Carbon\CarbonImmutable;
    use Illuminate\Database\Eloquent\Model;

    /**
     * @property string $file_name
     * @property int $size
     * @property string $sha1
     * @property string $pack_uuid
     * @property ?string $pack_format
     * @property ?string $description
     * @property CarbonImmutable $created_at
     * @property-read ?User $uploader
     */
    class ResourcePack extends Model {}
}

namespace FreshDoktor\MinecraftResourcePack\Services {
    use App\Models\Server;
    use App\Models\User;
    use FreshDoktor\MinecraftResourcePack\Exceptions\ResourcePackException;
    use FreshDoktor\MinecraftResourcePack\Models\ResourcePack;
    use Illuminate\Http\UploadedFile;

    class ResourcePackService
    {
        public const KEY_REQUIRED = 'require-resource-pack';

        public const KEY_PROMPT = 'resource-pack-prompt';

        public const STATUS_APPLIED = 'applied';

        public const STATUS_OUTDATED = 'outdated';

        public const STATUS_OTHER = 'other';

        public const STATUS_MISSING = 'missing';

        public function find(Server $server): ?ResourcePack {}

        /**
         * @return array{pack: ResourcePack, replaced: ?string, warnings: array<int, string>}
         *
         * @throws ResourcePackException
         */
        public function store(Server $server, UploadedFile $file, ?User $user): array {}

        public function delete(ResourcePack $pack): void {}

        /** @throws \Exception */
        public function apply(ResourcePack $pack, bool $required, string $prompt): void {}

        /** @throws \Exception */
        public function unapply(Server $server): void {}

        /** @param  array<string, string>|null  $properties */
        public function status(?ResourcePack $pack, ?array $properties): string {}

        public function promptText(?string $prompt): string {}

        public function downloadUrl(ResourcePack $pack): string {}

        public function publicUrlProblem(): ?string {}

        public function configuredMaxBytes(): int {}

        public function formatBytes(int $bytes): string {}
    }

    class ServerPropertiesService
    {
        /**
         * @return array<string, string>|null
         *
         * @throws \Exception
         */
        public function read(Server $server): ?array {}
    }
}
