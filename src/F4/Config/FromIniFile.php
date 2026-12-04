<?php

declare(strict_types=1);

namespace F4\Config;

use Attribute;
use ErrorException;
use F4\Config\ConfigAttribute;

use function error_get_last;
use function is_file;
use function parse_ini_file;
use function rtrim;
use function str_starts_with;

/**
 * Reads a constant's value from an INI file when create-config generates a configuration.
 *
 * The file is looked up in the project's config/ folder: settings.ini by default, or the name given as $file.
 * Pass $path to use another folder, relative to the project root unless it starts with "/".
 */
#[Attribute(Attribute::TARGET_CLASS_CONSTANT)]
class FromIniFile extends ConfigAttribute
{

    public const string DEFAULT_PATH = "settings.ini";
    public const string DEFAULT_DIRECTORY = "config/";

    protected string $name = '';
    protected string $file = '';
    protected string $path = '';
    protected string $projectPath = '';

    public function __construct(string $name, ?string $file = null, ?string $path = null)
    {
        $this->name = $name;
        if($file) {
            $this->file = $file;
        }
        if($path) {
            $this->path = $path;
        }
    }

    /**
     * Sets the project root that config/ and a relative $path are resolved against.
     */
    public function setProjectPath(string $projectPath): void
    {
        $this->projectPath = $projectPath;
    }

    public function setPath(string $path): void
    {
        $this->path = $path;
    }

    public function getFilename(): string
    {
        $directory = $this->path ?: self::DEFAULT_DIRECTORY;
        if (!str_starts_with(haystack: $directory, needle: '/')) {
            $directory = $this->projectPath . $directory;
        }
        return rtrim(string: $directory, characters: '/') . '/' . ($this->file ?: self::DEFAULT_PATH);
    }

    /**
     * Returns the value of the named key, or null when the key is absent.
     * A missing settings.ini also gives null; a missing or invalid file named explicitly is an error.
     */
    public function getValue(): mixed 
    {
        $filename = $this->getFilename();
        if (!is_file(filename: $filename)) {
            if ($this->file) {
                throw new ErrorException(message: "Could not find ini file {$filename}");
            }
            return null;
        }
        if (($parsedFile = @parse_ini_file(filename: $filename, process_sections: false, scanner_mode: INI_SCANNER_TYPED)) === false) {
            $reason = error_get_last()['message'] ?? 'unknown error';
            throw new ErrorException(message: "Could not parse ini file {$filename}: {$reason}");
        }
        return $parsedFile[$this->name] ?? null;
    }

}
