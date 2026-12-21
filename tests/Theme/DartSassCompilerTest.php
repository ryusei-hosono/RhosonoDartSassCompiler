<?php declare(strict_types=1);

namespace Rhosono\DartSassCompiler\Tests\Theme;

use Rhosono\DartSassCompiler\Theme\DartSassCompiler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use ScssPhp\ScssPhp\OutputStyle;
use Shopware\Storefront\Theme\AbstractCompilerConfiguration;
use Shopware\Storefront\Theme\AbstractScssCompiler;
use Shopware\Storefront\Theme\CompilerConfiguration;
use Symfony\Component\Filesystem\Filesystem;

final class DartSassCompilerTest extends TestCase
{
    private Filesystem $filesystem;

    private string $tempRoot;

    /** @var array<string, mixed> */
    private array $originalServerEnv = [];

    /** @var array<string, string|false> */
    private array $originalProcessEnv = [];

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->tempRoot = rtrim(sys_get_temp_dir(), '/') . '/rhosono_dart_sass_test_' . bin2hex(random_bytes(8));
        $this->filesystem->mkdir([
            $this->tempRoot . '/project',
            $this->tempRoot . '/cache',
            $this->tempRoot . '/imports',
        ]);

        foreach (['RHOSONO_DART_SASS_BIN', 'RHOSONO_DART_SASS_DISABLE'] as $var) {
            if (\array_key_exists($var, $_SERVER)) {
                $this->originalServerEnv[$var] = $_SERVER[$var];
                unset($_SERVER[$var]);
            }
            $this->originalProcessEnv[$var] = getenv($var);
            putenv($var);
        }
    }

    protected function tearDown(): void
    {
        foreach (['RHOSONO_DART_SASS_BIN', 'RHOSONO_DART_SASS_DISABLE'] as $var) {
            if (\array_key_exists($var, $this->originalServerEnv)) {
                $_SERVER[$var] = $this->originalServerEnv[$var];
            } else {
                unset($_SERVER[$var]);
            }

            $original = $this->originalProcessEnv[$var];
            if (\is_string($original)) {
                putenv($var . '=' . $original);
            } else {
                putenv($var);
            }
        }

        $this->originalServerEnv = [];
        $this->originalProcessEnv = [];

        if (is_dir($this->tempRoot)) {
            $this->filesystem->remove($this->tempRoot);
        }
    }

    public function testInlineValidationSnippetDelegatesDirectlyToInnerWithoutSpawningBinary(): void
    {
        $_SERVER['RHOSONO_DART_SASS_BIN'] = $this->tempRoot . '/does-not-exist';

        $inner = $this->createRecordingInner('/* inner-css */');
        $logger = new RecordingLogger();
        $compiler = $this->createCompiler($inner, $logger);

        $config = new CompilerConfiguration([
            'importPaths' => [$this->tempRoot . '/imports'],
            'outputStyle' => OutputStyle::COMPRESSED,
        ]);

        $scss = '$brand: #111827; .sample { color: $brand; }';
        $result = $compiler->compileString($config, $scss, '/virtual/sample.scss');

        self::assertSame('/* inner-css */', $result);
        self::assertSame(1, $inner->calls);
        self::assertSame($scss, $inner->lastScss);
        self::assertSame('/virtual/sample.scss', $inner->lastPath);
        self::assertSame([], $logger->records);
    }

    public function testEmptyImportPathsDelegatesDirectlyToInner(): void
    {
        $_SERVER['RHOSONO_DART_SASS_BIN'] = $this->tempRoot . '/does-not-exist';

        $inner = $this->createRecordingInner('/* inner-empty */');
        $logger = new RecordingLogger();
        $compiler = $this->createCompiler($inner, $logger);

        $config = new CompilerConfiguration([
            'importPaths' => [],
            'outputStyle' => OutputStyle::COMPRESSED,
        ]);

        $scss = '@import "partial"; .sample { color: red; }';
        $result = $compiler->compileString($config, $scss);

        self::assertSame('/* inner-empty */', $result);
        self::assertSame(1, $inner->calls);
        self::assertSame([], $logger->records);
    }

    #[DataProvider('disableFlagProvider')]
    public function testDisableEnvVarDelegatesDirectlyToInner(string $value): void
    {
        $_SERVER['RHOSONO_DART_SASS_DISABLE'] = $value;
        $_SERVER['RHOSONO_DART_SASS_BIN'] = $this->tempRoot . '/does-not-exist';

        $inner = $this->createRecordingInner('/* inner-disabled */');
        $logger = new RecordingLogger();
        $compiler = $this->createCompiler($inner, $logger);

        $config = new CompilerConfiguration([
            'importPaths' => [$this->tempRoot . '/imports'],
            'outputStyle' => OutputStyle::COMPRESSED,
        ]);

        $scss = '@import "partial"; .sample { color: red; }';
        $result = $compiler->compileString($config, $scss);

        self::assertSame('/* inner-disabled */', $result);
        self::assertSame(1, $inner->calls);
        self::assertSame([], $logger->records);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function disableFlagProvider(): iterable
    {
        yield 'numeric one' => ['1'];
        yield 'lowercase true' => ['true'];
        yield 'uppercase true' => ['TRUE'];
        yield 'yes' => ['yes'];
        yield 'on with whitespace' => [' On '];
    }

    public function testDisableEnvVarSupportsProcessEnvironment(): void
    {
        putenv('RHOSONO_DART_SASS_DISABLE=true');
        $_SERVER['RHOSONO_DART_SASS_BIN'] = $this->tempRoot . '/does-not-exist';

        $inner = $this->createRecordingInner('/* inner-getenv */');
        $logger = new RecordingLogger();
        $compiler = $this->createCompiler($inner, $logger);

        $config = new CompilerConfiguration([
            'importPaths' => [$this->tempRoot . '/imports'],
        ]);

        $result = $compiler->compileString($config, '@import "partial";');

        self::assertSame('/* inner-getenv */', $result);
        self::assertSame(1, $inner->calls);
        self::assertSame([], $logger->records);
    }

    #[DataProvider('nonDisableFlagProvider')]
    public function testNonTruthyDisableEnvVarDoesNotBypassDartSass(string $value): void
    {
        $_SERVER['RHOSONO_DART_SASS_DISABLE'] = $value;
        $_SERVER['RHOSONO_DART_SASS_BIN'] = $this->tempRoot . '/does-not-exist';

        $inner = $this->createRecordingInner('/* inner-fallback */');
        $logger = new RecordingLogger();
        $compiler = $this->createCompiler($inner, $logger);

        $config = new CompilerConfiguration([
            'importPaths' => [$this->tempRoot . '/imports'],
        ]);

        $result = $compiler->compileString($config, '@import "partial";');

        self::assertSame('/* inner-fallback */', $result);
        self::assertSame(1, $inner->calls);
        self::assertCount(1, $logger->records);
        self::assertSame('warning', $logger->records[0]['level']);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function nonDisableFlagProvider(): iterable
    {
        yield 'numeric zero' => ['0'];
        yield 'false' => ['false'];
        yield 'empty' => [''];
    }

    public function testMissingOverrideBinaryLogsWarningAndFallsBackToInner(): void
    {
        $_SERVER['RHOSONO_DART_SASS_BIN'] = $this->tempRoot . '/missing-sass';

        $inner = $this->createRecordingInner('/* inner-missing-binary */');
        $logger = new RecordingLogger();
        $compiler = $this->createCompiler($inner, $logger);

        $config = new CompilerConfiguration([
            'importPaths' => [$this->tempRoot . '/imports'],
        ]);

        $result = $compiler->compileString($config, '@import "partial";');

        self::assertSame('/* inner-missing-binary */', $result);
        self::assertSame(1, $inner->calls);
        self::assertCount(1, $logger->records);
        self::assertSame('warning', $logger->records[0]['level']);
        self::assertStringContainsString('unavailable', $logger->records[0]['message']);
    }

    public function testNonExecutableOverrideBinaryLogsWarningAndFallsBackToInner(): void
    {
        $binary = $this->tempRoot . '/non-executable-sass';
        $this->filesystem->dumpFile($binary, "#!/bin/sh\nexit 0\n");
        chmod($binary, 0644);
        $_SERVER['RHOSONO_DART_SASS_BIN'] = $binary;

        $inner = $this->createRecordingInner('/* inner-non-exec */');
        $logger = new RecordingLogger();
        $compiler = $this->createCompiler($inner, $logger);

        $config = new CompilerConfiguration([
            'importPaths' => [$this->tempRoot . '/imports'],
        ]);

        $result = $compiler->compileString($config, '@import "partial";');

        self::assertSame('/* inner-non-exec */', $result);
        self::assertSame(1, $inner->calls);
        self::assertCount(1, $logger->records);
        self::assertSame('warning', $logger->records[0]['level']);
    }

    public function testCompilesExpandedAndCompressedStylesWithBundledBinary(): void
    {
        $this->requireExecutableBundledBinary();

        $this->filesystem->dumpFile(
            $this->tempRoot . '/imports/_variables.scss',
            "\$accent: #cf649a;\n",
        );

        $inner = $this->createRecordingInner('/* must-not-be-used */');
        $logger = new RecordingLogger();
        $compiler = $this->createCompiler($inner, $logger);

        $scss = "@import \"variables\";\n.badge {\n  color: \$accent;\n  font-weight: 700;\n}\n";

        $expandedConfig = new CompilerConfiguration([
            'importPaths' => [$this->tempRoot . '/imports'],
            'outputStyle' => OutputStyle::EXPANDED,
        ]);
        $expanded = $compiler->compileString($expandedConfig, $scss);

        self::assertSame(0, $inner->calls);
        self::assertSame([], $logger->records);
        self::assertStringContainsString(".badge {\n", $expanded);
        self::assertStringContainsString('color: #cf649a;', $expanded);

        $compressedConfig = new CompilerConfiguration([
            'importPaths' => [$this->tempRoot . '/imports'],
            'outputStyle' => OutputStyle::COMPRESSED,
        ]);
        $compressed = $compiler->compileString($compressedConfig, $scss);

        self::assertSame(0, $inner->calls);
        self::assertSame([], $logger->records);
        self::assertSame('.badge{color:#cf649a;font-weight:700}', trim($compressed));
    }

    public function testResolvesVendorAndCustomAliasSymlinksAndCleansUpTempDirectory(): void
    {
        $this->requireExecutableBundledBinary();

        $vendorDir = $this->tempRoot . '/project/vendor/shopware/storefront/Resources/app/storefront/vendor';
        $customLibDir = $this->tempRoot . '/custom-lib';

        $this->filesystem->dumpFile(
            $vendorDir . '/_vendor-token.scss',
            ".from-vendor { display: block; }\n",
        );
        $this->filesystem->dumpFile(
            $customLibDir . '/_custom-token.scss',
            ".from-custom { padding: 8px; }\n",
        );

        $resolveMappings = [
            '~custom-lib' => $customLibDir,
        ];
        $resolver = static function (string $path) use ($resolveMappings): ?string {
            return $resolveMappings[$path] ?? null;
        };

        $beforeTemp = $this->listTempAliasDirectories();
        $inner = $this->createRecordingInner('/* must-not-be-used */');
        $logger = new RecordingLogger();
        $compiler = $this->createCompiler($inner, $logger);

        $config = new CompilerConfiguration([
            'importPaths' => [$this->tempRoot . '/imports', $resolver],
            'outputStyle' => OutputStyle::COMPRESSED,
        ]);

        $scss = "@import \"~vendor/vendor-token\";\n@import \"~custom-lib/custom-token\";\n";
        $result = $compiler->compileString($config, $scss);

        self::assertSame(0, $inner->calls);
        self::assertSame([], $logger->records);
        self::assertStringContainsString('.from-vendor{display:block}', $result);
        self::assertStringContainsString('.from-custom{padding:8px}', $result);
        self::assertSame($beforeTemp, $this->listTempAliasDirectories());
    }

    public function testInvalidScssLogsWarningFallsBackToInnerAndCleansUpTempDirectory(): void
    {
        $this->requireExecutableBundledBinary();

        $beforeTemp = $this->listTempAliasDirectories();
        $inner = $this->createRecordingInner('/* inner-on-error */');
        $logger = new RecordingLogger();
        $compiler = $this->createCompiler($inner, $logger);

        $config = new CompilerConfiguration([
            'importPaths' => [$this->tempRoot . '/imports'],
            'outputStyle' => OutputStyle::COMPRESSED,
        ]);

        $result = $compiler->compileString($config, '@import "does-not-exist-anywhere"; .broken { color: ; }');

        self::assertSame('/* inner-on-error */', $result);
        self::assertSame(1, $inner->calls);
        self::assertCount(1, $logger->records);
        self::assertSame('warning', $logger->records[0]['level']);
        self::assertStringContainsString('non-zero status', $logger->records[0]['message']);
        self::assertSame($beforeTemp, $this->listTempAliasDirectories());
    }

    private function createCompiler(AbstractScssCompiler $inner, RecordingLogger $logger): DartSassCompiler
    {
        return new DartSassCompiler(
            $inner,
            $logger,
            $this->tempRoot . '/project',
            $this->tempRoot . '/cache',
        );
    }

    private function createRecordingInner(string $returnValue): RecordingInnerCompiler
    {
        return new RecordingInnerCompiler($returnValue);
    }

    private function requireExecutableBundledBinary(): void
    {
        $arch = strtolower(php_uname('m'));
        $isMusl = is_file('/lib/ld-musl-aarch64.so.1')
            || is_file('/lib/ld-musl-x86_64.so.1')
            || is_file('/etc/alpine-release');

        $folder = match (true) {
            \PHP_OS_FAMILY === 'Linux' && ($arch === 'aarch64' || $arch === 'arm64') => $isMusl ? 'dart-sass-linux-arm64-musl' : 'dart-sass-linux-arm64',
            \PHP_OS_FAMILY === 'Linux' && ($arch === 'x86_64' || $arch === 'amd64') => $isMusl ? 'dart-sass-linux-x64-musl' : 'dart-sass-linux-x64',
            \PHP_OS_FAMILY === 'Darwin' && $arch === 'arm64' => 'dart-sass-macos-arm64',
            default => null,
        };

        if ($folder === null) {
            self::markTestSkipped('No bundled Dart Sass binary matches this platform.');
        }

        $binary = \dirname(__DIR__, 2) . '/bin/' . $folder . '/sass';
        if (!is_file($binary) || !is_executable($binary)) {
            self::markTestSkipped(\sprintf('Bundled Dart Sass binary not found at %s.', $binary));
        }
    }

    /**
     * @return list<string>
     */
    private function listTempAliasDirectories(): array
    {
        $matches = array_merge(
            glob(rtrim(sys_get_temp_dir(), '/') . '/rhosono_dart_sass_*') ?: [],
            glob($this->tempRoot . '/cache/rhosono_dart_sass_*') ?: [],
        );
        sort($matches);

        return $matches;
    }
}

// @phpstan-ignore shopware.internalClassExtends (Test double for decorated ScssPhpCompiler)
final class RecordingInnerCompiler extends AbstractScssCompiler
{
    public int $calls = 0;

    public ?string $lastScss = null;

    public ?string $lastPath = null;

    public function __construct(private readonly string $returnValue)
    {
    }

    public function compileString(
        AbstractCompilerConfiguration $config,
        string $scss,
        ?string $path = null,
    ): string {
        ++$this->calls;
        $this->lastScss = $scss;
        $this->lastPath = $path;

        return $this->returnValue;
    }
}

final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array<mixed>}> */
    public array $records = [];

    /**
     * @param mixed $level
     * @param string|\Stringable $message
     * @param array<mixed> $context
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->records[] = [
            'level' => \is_scalar($level) || $level instanceof \Stringable ? (string) $level : \get_debug_type($level),
            'message' => (string) $message,
            'context' => $context,
        ];
    }
}
