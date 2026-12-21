<?php declare(strict_types=1);

namespace Rhosono\DartSassCompiler\Theme;

use Psr\Log\LoggerInterface;
use ScssPhp\ScssPhp\OutputStyle;
use Shopware\Storefront\Theme\AbstractCompilerConfiguration;
use Shopware\Storefront\Theme\AbstractScssCompiler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Compiles Shopware theme SCSS using a bundled native Dart Sass binary and
 * falls back to the decorated ScssPhpCompiler whenever native execution is unavailable.
 *
 * @phpstan-ignore shopware.internalClassExtends (ThemeCompiler, ThemeService, and ThemeController require AbstractScssCompiler)
 */
final class DartSassCompiler extends AbstractScssCompiler
{
    private const PROCESS_TIMEOUT_SECONDS = 120.0;

    private const SILENCED_DEPRECATIONS = [
        'import',
        'global-builtin',
        'color-functions',
        'slash-div',
        'mixed-decls',
    ];

    private readonly Filesystem $filesystem;

    public function __construct(
        private readonly AbstractScssCompiler $inner,
        private readonly LoggerInterface $logger,
        private readonly string $projectDir,
        private readonly string $cacheDir,
    ) {
        $this->filesystem = new Filesystem();
    }

    public function compileString(
        AbstractCompilerConfiguration $config,
        string $scss,
        ?string $path = null,
    ): string {
        if ($this->isDisabled()) {
            return $this->inner->compileString($config, $scss, $path);
        }

        $importPaths = $config->getValue('importPaths') ?? [];

        // Keep tiny in-memory validations (such as SCSSValidator) inside PHP.
        if (!\is_array($importPaths) || $importPaths === [] || $this->isInlineValidationSnippet($scss)) {
            return $this->inner->compileString($config, $scss, $path);
        }

        $binary = $this->resolveBinary();
        $procOpenAvailable = $this->isProcOpenAvailable();
        if ($binary === null || !$procOpenAvailable) {
            $this->logger->warning('RhosonoDartSassCompiler: native Dart Sass binary or proc_open unavailable, falling back to ScssPhpCompiler.', [
                'binary' => $binary,
                'proc_open' => $procOpenAvailable,
            ]);

            return $this->inner->compileString($config, $scss, $path);
        }

        $aliasDir = null;

        try {
            $aliasDir = $this->createAliasDirectory();
            $loadPaths = $this->collectLoadPaths($importPaths, $aliasDir);

            $command = $this->buildCommand(
                $binary,
                $this->resolveOutputStyle($config->getValue('outputStyle')),
                $loadPaths
            );

            $process = new Process($command, $this->projectDir, null, $scss, self::PROCESS_TIMEOUT_SECONDS);
            $process->run();

            if ($process->isSuccessful()) {
                return $process->getOutput();
            }

            $this->logger->warning('RhosonoDartSassCompiler: Dart Sass exited with non-zero status, falling back to ScssPhpCompiler.', [
                'exitCode' => $process->getExitCode(),
                'stderr' => substr(trim($process->getErrorOutput()), 0, 500),
            ]);
        } catch (\Throwable $exception) {
            $this->logger->warning('RhosonoDartSassCompiler: native execution failed, falling back to ScssPhpCompiler.', [
                'exception' => $exception->getMessage(),
            ]);
        } finally {
            if ($aliasDir !== null) {
                $this->removeDirectory($aliasDir);
            }
        }

        return $this->inner->compileString($config, $scss, $path);
    }

    private function isInlineValidationSnippet(string $scss): bool
    {
        return \strlen($scss) < 4096
            && !str_contains($scss, '@import')
            && !str_contains($scss, '@use');
    }

    private function resolveOutputStyle(mixed $rawStyle): string
    {
        return $rawStyle === OutputStyle::EXPANDED ? 'expanded' : 'compressed';
    }

    private function isDisabled(): bool
    {
        $raw = $this->getEnvValue('RHOSONO_DART_SASS_DISABLE');
        if (!\is_string($raw)) {
            return false;
        }

        return \in_array(strtolower(trim($raw)), ['1', 'true', 'yes', 'on'], true);
    }

    private function isProcOpenAvailable(): bool
    {
        if (!\function_exists('proc_open')) {
            return false;
        }

        $disabled = \ini_get('disable_functions');
        if (!\is_string($disabled) || trim($disabled) === '') {
            return true;
        }

        $disabledFunctions = array_map(
            static fn (string $name): string => strtolower(trim($name)),
            explode(',', $disabled),
        );

        return !\in_array('proc_open', $disabledFunctions, true);
    }

    private function getEnvValue(string $name): mixed
    {
        if (\array_key_exists($name, $_SERVER)) {
            return $_SERVER[$name];
        }

        return getenv($name);
    }

    private function resolveBinary(): ?string
    {
        $override = $this->getEnvValue('RHOSONO_DART_SASS_BIN');
        if (\is_string($override) && $override !== '') {
            return is_file($override) && is_executable($override) ? $override : null;
        }

        $arch = strtolower(php_uname('m'));
        $isMusl = $this->isMuslLibc();
        $folder = match (true) {
            \PHP_OS_FAMILY === 'Linux' && ($arch === 'aarch64' || $arch === 'arm64') => $isMusl ? 'dart-sass-linux-arm64-musl' : 'dart-sass-linux-arm64',
            \PHP_OS_FAMILY === 'Linux' && ($arch === 'x86_64' || $arch === 'amd64') => $isMusl ? 'dart-sass-linux-x64-musl' : 'dart-sass-linux-x64',
            \PHP_OS_FAMILY === 'Darwin' && $arch === 'arm64' => 'dart-sass-macos-arm64',
            default => null,
        };

        if ($folder === null) {
            return null;
        }

        $candidate = \dirname(__DIR__, 2) . '/bin/' . $folder . '/sass';

        return is_file($candidate) && is_executable($candidate) ? $candidate : null;
    }

    private function isMuslLibc(): bool
    {
        return is_file('/lib/ld-musl-aarch64.so.1')
            || is_file('/lib/ld-musl-x86_64.so.1')
            || is_file('/etc/alpine-release');
    }

    /**
     * @param array<int, mixed> $importPaths
     *
     * @return list<string>
     */
    private function collectLoadPaths(array $importPaths, ?string $aliasDir): array
    {
        $loadPaths = [];
        $createdAliases = [];

        foreach ($importPaths as $entry) {
            if (\is_string($entry) && $entry !== '' && is_dir($entry)) {
                $loadPaths[$entry] = true;
                continue;
            }

            if ($entry instanceof \Closure && $aliasDir !== null) {
                foreach ($this->extractResolveMappings($entry) as $alias => $targetDir) {
                    if ($this->createAliasSymlink($aliasDir, $alias, $targetDir)) {
                        $createdAliases[$alias] = true;
                    }
                }
            }
        }

        if ($aliasDir !== null) {
            if (!isset($createdAliases['vendor'])) {
                $storefrontVendor = $this->projectDir . '/vendor/shopware/storefront/Resources/app/storefront/vendor';
                $this->createAliasSymlink($aliasDir, 'vendor', $storefrontVendor);
            }
            $loadPaths[$aliasDir] = true;
        }

        if (is_dir($this->projectDir)) {
            $loadPaths[$this->projectDir] = true;
        }

        return array_keys($loadPaths);
    }

    /**
     * Extracts Shopware's resolveMappings captured by ThemeCompiler::getResolveImportPathsCallback().
     *
     * @return array<string, string>
     */
    private function extractResolveMappings(\Closure $resolver): array
    {
        try {
            $reflection = new \ReflectionFunction($resolver);
            $vars = $reflection->getStaticVariables();
            $mappings = $vars['resolveMappings'] ?? [];
            if (!\is_array($mappings)) {
                return [];
            }

            $valid = [];
            foreach ($mappings as $alias => $targetDir) {
                if (\is_string($alias) && \is_string($targetDir)) {
                    $valid[ltrim($alias, '~')] = $targetDir;
                }
            }

            return $valid;
        } catch (\Throwable) {
            return [];
        }
    }

    private function createAliasSymlink(string $aliasDir, string $alias, string $targetDir): bool
    {
        if ($alias === '' || str_contains($alias, '/') || str_contains($alias, '\\') || !is_dir($targetDir)) {
            return false;
        }

        $linkPath = $aliasDir . '/~' . $alias;
        if (is_link($linkPath) || file_exists($linkPath)) {
            return true;
        }

        try {
            // @phpstan-ignore shopware.forbidLocalDiskWrite (Temporary ~alias symlink inside sys_get_temp_dir/cache, removed in finally)
            $this->filesystem->symlink($targetDir, $linkPath);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function createAliasDirectory(): ?string
    {
        $suffix = 'rhosono_dart_sass_' . bin2hex(random_bytes(8));
        $candidates = [
            rtrim(sys_get_temp_dir(), '/') . '/' . $suffix,
            rtrim($this->cacheDir, '/') . '/' . $suffix,
        ];

        foreach ($candidates as $dir) {
            try {
                // @phpstan-ignore shopware.forbidLocalDiskWrite (Temporary alias directory only, removed in finally)
                $this->filesystem->mkdir($dir, 0775);

                return $dir;
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    /**
     * @param list<string> $loadPaths
     *
     * @return list<string>
     */
    private function buildCommand(string $binary, string $outputStyle, array $loadPaths): array
    {
        $command = [
            $binary,
            '--stdin',
            '--style=' . $outputStyle,
            '--no-source-map',
            '--quiet-deps',
        ];

        foreach (self::SILENCED_DEPRECATIONS as $deprecation) {
            $command[] = '--silence-deprecation=' . $deprecation;
        }

        foreach ($loadPaths as $loadPath) {
            $command[] = '--load-path=' . $loadPath;
        }

        return $command;
    }

    private function removeDirectory(string $dir): void
    {
        try {
            // @phpstan-ignore shopware.forbidLocalDiskWrite (Cleanup of temporary alias directory created above)
            $this->filesystem->remove($dir);
        } catch (\Throwable) {
            // Best-effort cleanup of temporary alias directory.
        }
    }
}
