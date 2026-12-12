<?php

declare(strict_types=1);

namespace F4\Tests;

use ErrorException;
use F4\Loader;
use F4\Tests\Fixtures\DefaultIniFileConfig;
use F4\Tests\Fixtures\EnvironmentSourcesConfig;
use F4\Tests\Fixtures\EnvironmentTypeMismatchConfig;
use F4\Tests\Fixtures\IniPathConfig;
use F4\Tests\Fixtures\IniSourcesConfig;
use F4\Tests\Fixtures\MissingIniFileConfig;
use F4\Tests\Fixtures\SensitiveTypesConfig;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

use function file_put_contents;
use function mkdir;
use function putenv;
use function rmdir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

final class LoaderTest extends TestCase
{
    private string $previousPath;
    private string $projectPath;

    protected function setUp(): void
    {
        $this->previousPath = Loader::getPath();
        $this->projectPath = sys_get_temp_dir() . '/' . uniqid('f4-loader-test-');
        mkdir($this->projectPath . '/config', recursive: true);
        Loader::setPath($this->projectPath);
    }

    protected function tearDown(): void
    {
        Loader::setPath($this->previousPath);
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->projectPath, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->projectPath);
        putenv('F4_TEST_DB_NAME');
        putenv('F4_TEST_PAGE_SIZE');
        putenv('F4_TEST_DB_PASSWORD');
        putenv('F4_TEST_RELEASE');
        putenv('F4_TEST_DB_PORT');
        putenv('F4_TEST_RATIO');
        putenv('F4_TEST_TIMEOUT');
        putenv('F4_TEST_FEATURES');
        unset($_ENV['F4_TEST_TIMEOUT'], $_SERVER['F4_TEST_TIMEOUT']);
    }

    /** Sets the variables EnvironmentSourcesConfig needs for its non-nullable constants. */
    private function setRequiredEnvironment(): void
    {
        putenv('F4_TEST_DB_NAME=projects');
        putenv('F4_TEST_PAGE_SIZE=50');
        putenv('F4_TEST_DB_PASSWORD=s3cret');
        putenv('F4_TEST_DB_PORT=5432');
        putenv('F4_TEST_RATIO=0.5');
    }

    private function writeProjectFile(string $name, string $contents): void
    {
        @mkdir(dirname($this->projectPath . '/' . $name), recursive: true);
        file_put_contents($this->projectPath . '/' . $name, $contents);
    }

    public function testIniFilesAreReadFromTheConfigFolder(): void
    {
        putenv('F4_TEST_RELEASE=2026.12');
        $this->writeProjectFile('config/.env', "DB_HOST=\"db.internal\"\n");
        $this->writeProjectFile('config/settings.ini', <<<'INI'
            [access]
            ADMIN_EMAILS[] = "ops@example.org"
            ADMIN_EMAILS[] = "lead@example.org"
            RATE_LIMITS[api] = 60
            RATE_LIMITS[web] = 600
            MAINTENANCE = off
            RELEASE = "${F4_TEST_RELEASE}"
            DB_PORT = 05432
            VERSION = 1.10
            INI);
        $config = Loader::generateConfigurationFile(templateClassName: IniSourcesConfig::class);

        $this->assertStringContainsString("public const string DB_HOST = 'db.internal';", $config);
        $this->assertStringContainsString('Populated from DB_HOST in .env file', $config);
        $this->assertStringContainsString("public const array ADMIN_EMAILS = ['ops@example.org', 'lead@example.org'];", $config);
        $this->assertStringContainsString("public const array RATE_LIMITS = ['api' => 60, 'web' => 600];", $config);
        $this->assertStringContainsString('public const bool MAINTENANCE = false;', $config);
        // Values are read as written: ${VAR} is not expanded, and numbers keep their text in string constants.
        $this->assertStringContainsString("public const string RELEASE = '\${F4_TEST_RELEASE}';", $config);
        $this->assertStringContainsString("public const string DB_PORT = '05432';", $config);
        $this->assertStringContainsString("public const string VERSION = '1.10';", $config);
        $this->assertStringContainsString('public const ?string ABSENT_KEY = null;', $config);
    }

    public function testIniFilesAreNotReadFromTheProjectRoot(): void
    {
        $this->writeProjectFile('.env', "DB_HOST=\"db.internal\"\n");
        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage("Could not find ini file {$this->projectPath}/config/.env");
        Loader::generateConfigurationFile(templateClassName: IniSourcesConfig::class);
    }

    public function testPathIsRelativeToTheProjectRoot(): void
    {
        $this->writeProjectFile('deploy/deploy.ini', "REGION = \"eu-central\"\n");
        $config = Loader::generateConfigurationFile(templateClassName: IniPathConfig::class);
        $this->assertStringContainsString("public const string REGION = 'eu-central';", $config);
    }

    public function testMissingNamedFileIsAnError(): void
    {
        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage("Could not find ini file {$this->projectPath}/config/absent.ini");
        Loader::generateConfigurationFile(templateClassName: MissingIniFileConfig::class);
    }

    public function testInvalidFileIsAnError(): void
    {
        $this->writeProjectFile('config/settings.ini', "REGION[ = x\n");
        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage("Could not parse ini file {$this->projectPath}/config/settings.ini");
        Loader::generateConfigurationFile(templateClassName: DefaultIniFileConfig::class);
    }

    public function testMissingDefaultFileGivesNull(): void
    {
        $config = Loader::generateConfigurationFile(templateClassName: DefaultIniFileConfig::class);
        $this->assertStringContainsString('public const ?string REGION = null;', $config);
    }

    public function testEnvironmentVariablesAndSensitiveValues(): void
    {
        putenv('F4_TEST_DB_NAME=projects');
        putenv('F4_TEST_PAGE_SIZE=50');
        putenv('F4_TEST_DB_PASSWORD=s3cret');
        putenv('F4_TEST_DB_PORT=05432');
        putenv('F4_TEST_RATIO=2');
        $config = Loader::generateConfigurationFile(templateClassName: EnvironmentSourcesConfig::class);

        $this->assertStringContainsString("public const string DB_NAME = 'projects';", $config);
        $this->assertStringContainsString('Populated from F4_TEST_DB_NAME environment variable', $config);
        $this->assertStringContainsString('public const int PAGE_SIZE = 50;', $config);
        $this->assertStringContainsString('Populated from F4_TEST_PAGE_SIZE environment variable', $config);

        // A string constant keeps the variable's text; an int is cast to float; an unset variable gives null where allowed.
        $this->assertStringContainsString("public const string DB_PORT = '05432';", $config);
        $this->assertStringContainsString('public const float RATIO = 2.0;', $config);
        $this->assertStringContainsString('public const ?int TIMEOUT = null;', $config);

        // A value read from a source is written even when sensitive data is stripped; a literal is blanked.
        $this->assertStringContainsString("public const string DB_PASSWORD = 's3cret';", $config);
        $this->assertStringContainsString("public const string API_KEY = '';", $config);
        $this->assertStringNotContainsString('literal-secret', $config);

        $kept = Loader::generateConfigurationFile(templateClassName: EnvironmentSourcesConfig::class, stripSensitiveData: false);
        $this->assertStringContainsString("public const string API_KEY = 'literal-secret';", $kept);
    }

    public function testStringConstantsKeepEnvironmentTextAsWritten(): void
    {
        putenv('F4_TEST_DB_NAME=true');
        putenv('F4_TEST_PAGE_SIZE=50');
        putenv('F4_TEST_DB_PASSWORD=null');
        putenv('F4_TEST_DB_PORT=1.10');
        putenv('F4_TEST_RATIO=0.25');
        $config = Loader::generateConfigurationFile(templateClassName: EnvironmentSourcesConfig::class);

        $this->assertStringContainsString("public const string DB_NAME = 'true';", $config);
        $this->assertStringContainsString("public const string DB_PASSWORD = 'null';", $config);
        $this->assertStringContainsString("public const string DB_PORT = '1.10';", $config);
        $this->assertStringContainsString('public const float RATIO = 0.25;', $config);
    }

    public function testEnvironmentValueThatCannotBeCastIsAnError(): void
    {
        putenv('F4_TEST_PAGE_SIZE=many');
        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage('Class constant PAGE_SIZE could not be populated from F4_TEST_PAGE_SIZE environment variable: cannot cast string to int');
        Loader::generateConfigurationFile(templateClassName: EnvironmentTypeMismatchConfig::class);
    }

    public function testUnsetEnvironmentVariableIsAnErrorForNonNullableConstant(): void
    {
        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage('Class constant PAGE_SIZE could not be populated from F4_TEST_PAGE_SIZE environment variable: cannot cast null to int');
        Loader::generateConfigurationFile(templateClassName: EnvironmentTypeMismatchConfig::class);
    }

    public function testIniKeywordsStayTextInStringConstants(): void
    {
        $this->writeProjectFile('config/settings.ini', "REGION = on\n");
        $config = Loader::generateConfigurationFile(templateClassName: DefaultIniFileConfig::class);
        $this->assertStringContainsString("public const ?string REGION = 'on';", $config);
    }

    public function testArrayConstantsAreReadAsJson(): void
    {
        $this->setRequiredEnvironment();
        putenv('F4_TEST_FEATURES={"search":true,"limits":[10,20]}');
        $config = Loader::generateConfigurationFile(templateClassName: EnvironmentSourcesConfig::class);
        $this->assertStringContainsString("public const ?array FEATURES = ['search' => true, 'limits' => [10, 20]];", $config);
    }

    public function testArrayConstantWithInvalidJsonIsAnError(): void
    {
        putenv('F4_TEST_PAGE_SIZE=50');
        putenv('F4_TEST_FEATURES=[a,b]');
        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage('Class constant FEATURES could not be populated from F4_TEST_FEATURES environment variable: cannot cast string to array');
        Loader::generateConfigurationFile(templateClassName: EnvironmentTypeMismatchConfig::class);
    }

    public function testOnlyTheProcessEnvironmentIsRead(): void
    {
        $this->setRequiredEnvironment();
        $_ENV['F4_TEST_TIMEOUT'] = '5';
        $_SERVER['F4_TEST_TIMEOUT'] = '5';
        $config = Loader::generateConfigurationFile(templateClassName: EnvironmentSourcesConfig::class);
        $this->assertStringContainsString('public const ?int TIMEOUT = null;', $config);
    }

    public function testSensitiveLiteralsAreStrippedToTheEmptyValueOfTheirType(): void
    {
        $config = Loader::generateConfigurationFile(templateClassName: SensitiveTypesConfig::class);

        $this->assertStringContainsString("public const string API_KEY = '';", $config);
        $this->assertStringContainsString('public const int CLIENT_ID = 0;', $config);
        $this->assertStringContainsString('public const float SIGNING_RATIO = 0.0;', $config);
        $this->assertStringContainsString('public const bool BACKDOOR_ENABLED = false;', $config);
        $this->assertStringContainsString('public const array CREDENTIALS = [];', $config);
        $this->assertStringContainsString('public const ?int PIN = null;', $config);
        foreach (['secret', '12345', '0.75', 'admin', '1234'] as $literal) {
            $this->assertStringNotContainsString($literal, $config);
        }
    }
}
