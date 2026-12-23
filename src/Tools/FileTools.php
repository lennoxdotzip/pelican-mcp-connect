<?php

namespace LennoxDotZip\McpConnect\Tools;

use App\Enums\SubuserPermission;
use App\Repositories\Daemon\DaemonFileRepository;
use LennoxDotZip\McpConnect\Mcp\Param;
use LennoxDotZip\McpConnect\Mcp\Tool;
use LennoxDotZip\McpConnect\Mcp\ToolContext;
use LennoxDotZip\McpConnect\Mcp\ToolError;
use LennoxDotZip\McpConnect\Panel\Daemon;

final class FileTools
{
    private const int MAX_ENTRIES = 500;

    private const int DEFAULT_LINES = 1000;

    /** Roughly 25,000 tokens. */
    private const int MAX_CHARACTERS = 100000;

    /** @return list<Tool> */
    public static function tools(): array
    {
        return [
            new Tool(
                'list_files',
                'List files',
                'Lists a directory of a server. Directories end with a slash.',
                'files:read',
                [
                    'server' => Param::server(),
                    'path' => Param::string('Directory, / by default.')->optional(),
                ],
                self::list(...),
            ),
            new Tool(
                'read_file',
                'Read file',
                'Reads a text file. Long files are cut off; continue with offset. Use tail for the end of a log.',
                'files:read',
                [
                    'server' => Param::server(),
                    'path' => Param::string('File.'),
                    'offset' => Param::integer('First line to return, 1 by default.', 1)->optional(),
                    'limit' => Param::integer('Number of lines, 1000 by default.', 1)->optional(),
                    'tail' => Param::integer('Return only this many lines from the end instead.', 1)->optional(),
                ],
                self::read(...),
            ),
            new Tool(
                'search_files',
                'Find files by name',
                'Finds files and directories by name in a directory and everything below it. Does not search inside files.',
                'files:read',
                [
                    'server' => Param::server(),
                    'pattern' => Param::string('Part of the name, or a pattern with * and ?, at least 3 characters.'),
                    'path' => Param::string('Directory to search, / by default.')->optional(),
                ],
                self::search(...),
            ),
            new Tool(
                'get_download_url',
                'Get download link',
                'A link to download a file of any type and size directly from the node. It works once and only for a few minutes.',
                'files:read',
                ['server' => Param::server(), 'path' => Param::string('File.')],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'GET', '/files/download', ['file' => '/' . self::path($args['path'])]),
            ),
            new Tool(
                'edit_file',
                'Edit file',
                'Replaces a piece of text in a file and leaves the rest alone. The old text must occur exactly once unless replace_all is set.',
                'files:write',
                [
                    'server' => Param::server(),
                    'path' => Param::string('File.'),
                    'old_text' => Param::string('Exact text to replace, with enough context to be unique.'),
                    'new_text' => Param::string('Text to put in its place. Empty to delete it.'),
                    'replace_all' => Param::boolean('Replace every occurrence.')->optional(),
                ],
                self::edit(...),
                destructive: true,
            ),
            new Tool(
                'write_file',
                'Write file',
                'Creates a text file or overwrites it completely. Missing directories are created.',
                'files:write',
                [
                    'server' => Param::server(),
                    'path' => Param::string('File.'),
                    'content' => Param::string('The whole content.'),
                ],
                function (ToolContext $context, array $args): string {
                    $path = self::path($args['path']);
                    $context->clientText($context->server($args['server']), 'POST', '/files/write', ['file' => "/$path"], $args['content']);

                    return "Wrote /$path (" . strlen($args['content']) . ' bytes).';
                },
                destructive: true,
            ),
            new Tool(
                'create_directory',
                'Create directory',
                'Creates a directory.',
                'files:write',
                ['server' => Param::server(), 'path' => Param::string('Directory to create.')],
                function (ToolContext $context, array $args): string {
                    $path = self::path($args['path']);
                    $context->client($context->server($args['server']), 'POST', '/files/create-folder', ['root' => self::directory($path), 'name' => basename($path)]);

                    return "Created /$path/.";
                },
            ),
            new Tool(
                'move_file',
                'Move or rename file',
                'Moves or renames a file or directory.',
                'files:write',
                ['server' => Param::server(), 'from' => Param::string('Current path.'), 'to' => Param::string('New path.')],
                function (ToolContext $context, array $args): string {
                    [$from, $to] = [self::path($args['from']), self::path($args['to'])];
                    $context->client($context->server($args['server']), 'PUT', '/files/rename', ['root' => '/', 'files' => [['from' => $from, 'to' => $to]]]);

                    return "Moved /$from to /$to.";
                },
                destructive: true,
            ),
            new Tool(
                'copy_file',
                'Copy file',
                'Makes a copy of a file next to it. The node picks the name, e.g. "server copy.properties".',
                'files:write',
                ['server' => Param::server(), 'path' => Param::string('File to copy.')],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'POST', '/files/copy', ['location' => '/' . self::path($args['path'])]),
            ),
            new Tool(
                'delete_files',
                'Delete files',
                'Deletes files and directories with everything in them. This cannot be undone.',
                'files:write',
                ['server' => Param::server(), 'paths' => Param::strings('Files and directories.')],
                function (ToolContext $context, array $args): string {
                    $paths = array_map(self::path(...), $args['paths']);
                    $context->client($context->server($args['server']), 'POST', '/files/delete', ['root' => '/', 'files' => $paths]);

                    return 'Deleted /' . implode(', /', $paths) . '.';
                },
                destructive: true,
            ),
            new Tool(
                'compress_files',
                'Compress files',
                'Packs files and directories of one directory into an archive in the same directory.',
                'files:write',
                [
                    'server' => Param::server(),
                    'directory' => Param::string('Directory the files are in, / by default.')->optional(),
                    'files' => Param::strings('Names inside this directory.'),
                    'name' => Param::string('Name of the archive without extension.')->optional(),
                    'extension' => Param::string('Format, tar.gz by default.', ['zip', 'tar.gz', 'tar.xz', 'tar.bz2'])->optional(),
                ],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'POST', '/files/compress', array_filter([
                    'root' => '/' . self::path($args['directory'] ?? '/', allowRoot: true),
                    'files' => array_map(self::path(...), $args['files']),
                    'name' => $args['name'] ?? null,
                    'extension' => $args['extension'] ?? null,
                ], fn (mixed $value) => $value !== null)),
            ),
            new Tool(
                'extract_archive',
                'Extract archive',
                'Extracts an archive into the directory it is in. Existing files are overwritten.',
                'files:write',
                ['server' => Param::server(), 'path' => Param::string('Archive.')],
                function (ToolContext $context, array $args): string {
                    $path = self::path($args['path']);
                    $context->client($context->server($args['server']), 'POST', '/files/decompress', ['root' => self::directory($path), 'file' => basename($path)]);

                    return "Extracted /$path to " . self::directory($path) . '.';
                },
                destructive: true,
            ),
            new Tool(
                'set_file_mode',
                'Change file permissions',
                'Changes the Unix permissions of files.',
                'files:write',
                [
                    'server' => Param::server(),
                    'paths' => Param::strings('Files and directories.'),
                    'mode' => Param::string('Octal mode, e.g. 644 or 755.'),
                ],
                function (ToolContext $context, array $args): null {
                    if (!preg_match('/^[0-7]{3,4}$/D', $args['mode'])) {
                        throw new ToolError('The mode must be octal, e.g. 644.');
                    }

                    return $context->client($context->server($args['server']), 'POST', '/files/chmod', [
                        'root' => '/',
                        'files' => array_map(fn (string $path) => ['file' => self::path($path), 'mode' => $args['mode']], $args['paths']),
                    ]);
                },
            ),
            new Tool(
                'download_from_url',
                'Download from URL to server',
                'Lets the node download a public file into a directory of the server, e.g. a plugin or mod.',
                'files:write',
                [
                    'server' => Param::server(),
                    'url' => Param::string('https URL of the file.'),
                    'directory' => Param::string('Target directory, / by default.')->optional(),
                    'filename' => Param::string('Name to save it under. Taken from the URL by default.')->optional(),
                ],
                function (ToolContext $context, array $args): string {
                    $context->client($context->server($args['server']), 'POST', '/files/pull', array_filter([
                        'url' => $args['url'],
                        'directory' => '/' . self::path($args['directory'] ?? '/', allowRoot: true),
                        'filename' => isset($args['filename']) ? basename(self::path($args['filename'])) : null,
                        'foreground' => false,
                    ], fn (mixed $value) => $value !== null));

                    return 'The download was started. Check the directory with list_files.';
                },
                destructive: true,
            ),
            new Tool(
                'get_upload_url',
                'Get upload link',
                'A link to upload files of any type directly to the node: POST multipart/form-data with the field "files" and append &directory=/target to it.',
                'files:write',
                ['server' => Param::server()],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'GET', '/files/upload'),
                destructive: true,
            ),
        ];
    }

    /** @param  array<string, mixed>  $args */
    private static function list(ToolContext $context, array $args): string
    {
        $path = '/' . self::path($args['path'] ?? '/', allowRoot: true);
        $files = $context->client($context->server($args['server']), 'GET', '/files/list', ['directory' => $path]);
        $files = is_array($files) ? $files : [];

        $lines = array_map(
            fn (array $file) => $file['is_file']
                ? "{$file['name']}  {$file['size']} B  " . substr((string) $file['modified_at'], 0, 16)
                : "{$file['name']}/",
            array_slice($files, 0, self::MAX_ENTRIES),
        );

        if (count($files) > self::MAX_ENTRIES) {
            $lines[] = '… ' . (count($files) - self::MAX_ENTRIES) . ' more. Use search_files to find something specific.';
        }

        return "$path\n" . (implode("\n", $lines) ?: '(empty)');
    }

    /** @param  array<string, mixed>  $args */
    private static function read(ToolContext $context, array $args): string
    {
        $path = self::path($args['path']);
        $content = $context->clientText($context->server($args['server']), 'GET', '/files/contents', ['file' => "/$path"]);

        if (str_contains(substr($content, 0, 8000), "\0")) {
            throw new ToolError('This is not a text file. Use get_download_url to download it.');
        }

        $lines = explode("\n", $content);
        $total = count($lines);
        $tail = $args['tail'] ?? null;
        $first = $tail === null ? ($args['offset'] ?? 1) : max(1, $total - $tail + 1);
        $limit = $tail ?? $args['limit'] ?? self::DEFAULT_LINES;

        if ($first > $total) {
            throw new ToolError("The file has only $total lines.");
        }

        $selected = [];
        $size = 0;

        foreach (array_slice($lines, $first - 1, $limit) as $line) {
            $size += mb_strlen($line) + 1;

            if ($size > self::MAX_CHARACTERS && $selected !== []) {
                break;
            }

            $selected[] = $size > self::MAX_CHARACTERS ? mb_substr($line, 0, self::MAX_CHARACTERS) . ' … (line cut off)' : $line;
        }

        $last = $first + count($selected) - 1;
        $text = implode("\n", $selected);

        return $first === 1 && $last === $total ? $text : "$text\n\n[Lines $first to $last of $total. This line is not part of the file.]";
    }

    /** @param  array<string, mixed>  $args */
    private static function search(ToolContext $context, array $args): mixed
    {
        $server = $context->server($args['server']);
        $path = '/' . self::path($args['path'] ?? '/', allowRoot: true);

        if (!$context->user->can(SubuserPermission::FileRead, $server)) {
            throw new ToolError('The user may not see the files of this server.');
        }

        if (mb_strlen($args['pattern']) < 3) {
            throw new ToolError('The pattern must have at least 3 characters.');
        }

        $files = Daemon::call($server, fn () => resolve(DaemonFileRepository::class)->setServer($server)->search($args['pattern'], $path));

        if (!is_array($files) || isset($files['error'])) {
            throw new ToolError('The node could not search: ' . (is_string($files['error'] ?? null) ? $files['error'] : 'unknown error'));
        }

        $names = [];
        foreach (array_slice($files, 0, self::MAX_ENTRIES) as $file) {
            $names[] = ($file['name'] ?? '') . (($file['directory'] ?? false) ? '/' : '');
        }

        return $names === [] ? 'Nothing found.' : "Relative to $path:\n" . implode("\n", $names);
    }

    /** @param  array<string, mixed>  $args */
    private static function edit(ToolContext $context, array $args): string
    {
        $server = $context->server($args['server']);
        $path = self::path($args['path']);
        [$old, $new] = [$args['old_text'], $args['new_text']];

        if ($old === '' || $old === $new) {
            throw new ToolError($old === '' ? 'old_text is empty. Use write_file to create a file.' : 'old_text and new_text are the same.');
        }

        $content = $context->clientText($server, 'GET', '/files/contents', ['file' => "/$path"]);

        // The panel converts what it returns to UTF-8. Writing that back would change every umlaut.
        $raw = Daemon::call($server, fn () => resolve(DaemonFileRepository::class)->setServer($server)->getContent("/$path", config('panel.files.max_edit_size')));

        if ($raw !== $content) {
            throw new ToolError(mb_check_encoding($raw, 'UTF-8') ? 'The file changed while it was read. Try again.' : 'The file is not UTF-8, so editing it here would damage it. Use get_download_url and get_upload_url instead.');
        }

        $count = substr_count($content, $old);

        // Files from Windows: agents only see and send \n.
        if ($count === 0 && str_contains($content, "\r\n") && !str_contains($old, "\r")) {
            $old = str_replace("\n", "\r\n", $old);
            $new = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $new));
            $count = substr_count($content, $old);
        }

        if ($count === 0) {
            throw new ToolError('old_text does not occur in the file. Read the file again and copy the text exactly.');
        }

        if ($count > 1 && !($args['replace_all'] ?? false)) {
            throw new ToolError("old_text occurs $count times. Add more context to make it unique, or set replace_all.");
        }

        $context->clientText($server, 'POST', '/files/write', ['file' => "/$path"], str_replace($old, $new, $content));

        return "Replaced $count " . ($count === 1 ? 'occurrence' : 'occurrences') . " in /$path.";
    }

    /** Path relative to the server's root, without leading slash. */
    public static function path(string $path, bool $allowRoot = false): string
    {
        $parts = array_values(array_filter(explode('/', $path), fn (string $part) => $part !== '' && $part !== '.'));

        if (in_array('..', $parts, true)) {
            throw new ToolError('The path may not contain "..".');
        }

        if ($parts === [] && !$allowRoot) {
            throw new ToolError('The path may not be empty or the root of the server.');
        }

        return implode('/', $parts);
    }

    private static function directory(string $path): string
    {
        $directory = dirname("/$path");

        return $directory === '\\' ? '/' : $directory;
    }
}
