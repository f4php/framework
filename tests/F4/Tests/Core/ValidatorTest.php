<?php

declare(strict_types=1);

namespace F4\Tests\Core;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use F4\Core\Validator;
use F4\Core\Validator\ValidationFailedException;
use F4\Core\Validator\ArrayOf;
use F4\Core\Validator\ArrayKeys;
use F4\Core\Validator\CastBool;
use F4\Core\Validator\CastBoolean;
use F4\Core\Validator\CastFloat;
use F4\Core\Validator\CastInt;
use F4\Core\Validator\CastInteger;
use F4\Core\Validator\Custom;
use F4\Core\Validator\DefaultValue;
use F4\Core\Validator\Filter;
use F4\Core\Validator\IsBool;
use F4\Core\Validator\IsBoolean;
use F4\Core\Validator\IsDivisibleBy;
use F4\Core\Validator\IsEmail;
use F4\Core\Validator\IsFloat;
use F4\Core\Validator\IsGreaterThan;
use F4\Core\Validator\IsGreaterThanOrEqual;
use F4\Core\Validator\IsInt;
use F4\Core\Validator\IsInteger;
use F4\Core\Validator\IsIpAddress;
use F4\Core\Validator\IsLessThan;
use F4\Core\Validator\IsLessThanOrEqual;
use F4\Core\Validator\IsNotEmpty;
use F4\Core\Validator\IsOneOf;
use F4\Core\Validator\IsRegExpMatch;
use F4\Core\Validator\IsUuid;
use F4\Core\Validator\IsUrl;
use F4\Core\Validator\Max;
use F4\Core\Validator\Min;
use F4\Core\Validator\NullIfEmpty;
use F4\Core\Validator\OneOf;
use F4\Core\Validator\RegExp;
use F4\Core\Validator\Replace;
use F4\Core\Validator\SanitizedString;
use F4\Core\Validator\SanitizedUrl;
use F4\Core\Validator\SanitizedUuid;
use F4\Core\Validator\Trim;
use F4\Core\Validator\TruncateAt;
use F4\Core\Validator\UnsafeString;
use F4\Core\Validator\ValidationContext;
use F4\Core\Validator\ValidatorAttributeInterface;

use ErrorException;
use InvalidArgumentException;
use TypeError;

use function sprintf;

final class ValidatorTest extends TestCase
{
    public function testStringSanitizationByDefault(): void
    {
        $validator = new Validator(flags: Validator::SANITIZE_STRINGS_BY_DEFAULT);
        $arguments = $validator->getFilteredArguments(
            function (string $arg): void {
            },
            [
                'arg' => '<p>Unsafe string</p>',
            ],
        );

        $this->assertSame('&lt;p&gt;Unsafe string&lt;/p&gt;', $arguments['arg']);
    }
    public function testNoStringSanitizationByDefault(): void
    {
        $validator = new Validator(flags: ~Validator::SANITIZE_STRINGS_BY_DEFAULT);
        $arguments = $validator->getFilteredArguments(
            function (string $arg): void {
            },
            [
                'arg' => '<p>Unsafe string</p>',
            ],
        );

        $this->assertSame('<p>Unsafe string</p>', $arguments['arg']);
    }
    public function testCasting(): void
    {
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[CastBool] bool $bool1, #[CastBool] bool $bool2, #[CastBoolean] bool $bool3, #[CastBoolean] bool $bool4, #[CastInt] int $int1, #[CastInt] int $int2, #[CastInteger] int $int3, #[CastInteger] int $int4, #[CastInteger] int $int5, #[CastFloat] float $float1, #[CastFloat] float $float2, #[CastFloat] float $float3): void {
            },
            [
                'bool1' => 1,
                'bool2' => 0,
                'bool3' => 'true',
                'bool4' => 'false',

                'int1' => '1',
                'int2' => '-1',
                'int3' => '2',
                'int4' => '-2',
                'int5' => '0',

                'float1' => '-2.2',
                'float2' => '5.67',
                'float3' => '0',
            ],
        );

        $this->assertSame(true, $arguments['bool1']);
        $this->assertSame(false, $arguments['bool2']);
        $this->assertSame(true, $arguments['bool3']);
        $this->assertSame(false, $arguments['bool4']);

        $this->assertSame(1, $arguments['int1']);
        $this->assertSame(-1, $arguments['int2']);
        $this->assertSame(2, $arguments['int3']);
        $this->assertSame(-2, $arguments['int4']);
        $this->assertSame(0, $arguments['int5']);

        $this->assertSame(-2.2, $arguments['float1']);
        $this->assertSame(5.67, $arguments['float2']);
        $this->assertSame(0.0, $arguments['float3']);
    }
    public function testValidValidationAttributes(): void
    {
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[IsInt] int $int1, #[IsInt] int $int2, #[IsInt] int $int3, #[IsInteger] int $int4, #[IsInteger] int $int5, #[IsInteger] int $int6, #[IsBool] bool $bool1, #[IsBoolean] bool $bool2, #[IsFloat] float $float1, #[IsFloat] float $float2, #[IsFloat] float $float3, #[IsEmail] string $email1, #[IsNotEmpty] string $notempty1, #[IsUrl] string $url1, #[IsUuid] string $uuid1, #[IsOneOf(['1', '2', 3])] string $oneof1, #[IsOneOf(['1', '2', 3])] int $oneof2): void {
            },
            [
                'int1' => 5,
                'int2' => -5,
                'int3' => 0,
                'int4' => 4,
                'int5' => 5,
                'int6' => 6,
                'bool1' => true,
                'bool2' => false,
                'float1' => 1.1,
                'float2' => 0.0,
                'float3' => 2.3,
                'email1' => 'valid@email.test',
                'notempty1' => 'non-empty value',
                'url1' => 'https://test.com/?param=value',
                'uuid1' => '9c5b94b1-35ad-49bb-b118-8e8fc24abf80',
                'oneof1' => '2',
                'oneof2' => 3,
            ],
        );

        $this->assertSame(5, $arguments['int1']);
        $this->assertSame(-5, $arguments['int2']);
        $this->assertSame(0, $arguments['int3']);
        $this->assertSame(4, $arguments['int4']);
        $this->assertSame(5, $arguments['int5']);
        $this->assertSame(6, $arguments['int6']);

        $this->assertSame(true, $arguments['bool1']);
        $this->assertSame(false, $arguments['bool2']);

        $this->assertSame(1.1, $arguments['float1']);
        $this->assertSame(0.0, $arguments['float2']);
        $this->assertSame(2.3, $arguments['float3']);

        $this->assertSame('valid@email.test', $arguments['email1']);

        $this->assertSame('non-empty value', $arguments['notempty1']);

        $this->assertSame('https://test.com/?param=value', $arguments['url1']);

        $this->assertSame('9c5b94b1-35ad-49bb-b118-8e8fc24abf80', $arguments['uuid1']);


        $this->assertSame('2', $arguments['oneof1']);
        $this->assertSame(3, $arguments['oneof2']);

    }
    public function testValidSanitizationAttributes(): void
    {
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[UnsafeString] string $unsafe1, #[SanitizedString] string $sanitized1, #[Trim] string $trim1, #[Min(10)] int $min1, #[Max(20)] int $max1, #[Filter(FILTER_VALIDATE_BOOLEAN)] bool $filter1, #[Filter(FILTER_VALIDATE_BOOLEAN)] bool $filter2, #[OneOf(['a', 'b', 'c'])] string $oneof3, #[OneOf(['a', 'b', 'c'])] string $oneof4 = 'd', #[RegExp('/a([a-z0-9]+)g/', 1)] string $regexp1 = '', #[DefaultValue('default')] string $default1 = 'non-default-value', ): void {
            },
            [
                'unsafe1' => '<p>Unsafe string</p>',
                'sanitized1' => '<p>Unsafe string</p>',
                'trim1' => '   trimmed     ',
                'min1' => 8,
                'max1' => 22,
                'filter1' => 'true',
                'filter2' => 'false',
                'oneof3' => 'b',
                'oneof4' => 'e',
                'regexp1' => 'abcdefg',
            ],
        );

        $this->assertSame('<p>Unsafe string</p>', $arguments['unsafe1']);
        $this->assertSame('&lt;p&gt;Unsafe string&lt;/p&gt;', $arguments['sanitized1']);

        $this->assertSame('trimmed', $arguments['trim1']);

        $this->assertSame(10, $arguments['min1']);
        $this->assertSame(20, $arguments['max1']);

        $this->assertSame(true, $arguments['filter1']);
        $this->assertSame(false, $arguments['filter2']);

        $this->assertSame('b', $arguments['oneof3']);
        $this->assertSame('d', $arguments['oneof4']);

        $this->assertSame('bcdef', $arguments['regexp1']);

        $this->assertSame('default', $arguments['default1']);

    }
    public function testSequenceOfAttributes(): void
    {
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[OneOf(['a', 'b', 'c'])] #[DefaultValue('c')] string $oneof1 = 'd', ): void {
            },
            [
                'oneof1' => '',
            ],
        );
        $this->assertSame('c', $arguments['oneof1']);
    }
    public function testArrayKeys(): void
    {
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[ArrayKeys(['name' => new SanitizedString, 'email' => new IsEmail])] array $fields1 = [], ): void {
            },
            [
                'fields1' => [
                    'name' => '<b>name</b>',
                    'email' => 'valid@email.test',
                ],
            ],
        );
        $this->assertSame(['name' => '&lt;b&gt;name&lt;/b&gt;', 'email' => 'valid@email.test'], $arguments['fields1']);
    }
    public function testArrayKeysIncorrectArguments(): void
    {
        $this->expectException(TypeError::class);
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[ArrayKeys(['key' => 'invalid-value'])] string $fields1, ): void {
            },
            [
                'fields1' => [],
            ],
        );
    }
    public function testArrayKeysIncorrectArguments2(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[ArrayKeys(['string'])] string $fields1, ): void {
            },
            [
                'fields1' => [],
            ],
        );
    }
    public function testArrayOfIncorrectArguments(): void
    {
        $this->expectException(TypeError::class);
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[ArrayOf('invalid-string')] string $fields1, ): void {
            },
            [
                'fields1' => [],
            ],
        );
    }
    public function testArrayOf(): void
    {
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[ArrayOf(new SanitizedString())] array $array1 = [], ): void {
            },
            [
                'array1' => ['a', '<b></b>'],
            ],
        );
        $this->assertSame(['a', '&lt;b&gt;&lt;/b&gt;'], $arguments['array1']);
    }
    public function testArrayOfAssociative(): void
    {
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[ArrayOf(new SanitizedString())] array $array1 = [], ): void {
            },
            [
                'array1' => ['a' => 'b', 'c' => '<b></b>'],
            ],
        );
        $this->assertSame(['a' => 'b', 'c' => '&lt;b&gt;&lt;/b&gt;'], $arguments['array1']);
    }
    public function testFallbackToDefaultValue(): void
    {
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[OneOf(['a', 'b', 'c'])] string $oneof1 = 'd', ): void {
            },
            [
                'oneof1' => '',
            ],
        );
        $this->assertSame('d', $arguments['oneof1']);
    }
    public function testDefaultValueAsFallback(): void
    {
        $validator = new Validator();
        $closure = function (#[DefaultValue('a')] string $default1, ): void {
        };
        $arguments = $validator->getFilteredArguments(
            $closure,
            [
                'oneof1' => null,
            ],
        );
        $this->assertSame('a', $arguments['default1']);
    }
    public function testNullAsDefaultValueAttributes(): void
    {
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[DefaultValue(null)] string $default1, ): void {
            },
            [
            ],
        );
        $this->assertSame(null, $arguments['default1']);
    }
    public function testStrictTypeCheckWithNull(): void
    {
        $validator = new Validator();
        $closure = function (#[OneOf(['a', 'b', 'c'])] ?string $oneof1, ): void {
        };
        $arguments = $validator->getFilteredArguments(
            $closure,
            [
                'oneof1' => 'd',
            ],
        );
        $this->assertSame(null, $arguments['oneof1']);
    }
    public function testStrictTypeCheck(): void
    {
        $this->expectException(TypeError::class);
        $validator = new Validator();
        $closure = function (#[OneOf(['a', 'b', 'c'])] string $oneof1, ): void {
        };
        $arguments = $validator->getFilteredArguments(
            $closure,
            [
                'oneof1' => '',
            ],
        );
        ($closure)($arguments); // null cannot be passed as string, and there's no other default available for $oneof1
    }
    public function testInvalidInteger(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator();
        $validator->getFilteredArguments(
            function (#[IsInt] int $int1): void {
            },
            [
                'int1' => 'not-an-integer',
            ],
        );
    }
    public function testInvalidBoolean(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator();
        $validator->getFilteredArguments(
            function (#[IsBool] bool $bool1): void {
            },
            [
                'bool1' => 'not-a-boolean',
            ],
        );
    }
    public function testInvalidFloat(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator();
        $validator->getFilteredArguments(
            function (#[IsFloat] float $float1): void {
            },
            [
                'float1' => 'not-a-float',
            ],
        );
    }
    public function testInvalidEmail(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator();
        $validator->getFilteredArguments(
            function (#[IsEmail] string $email1): void {
            },
            [
                'email1' => 'not-an-email',
            ],
        );
    }
    public function testInvalidOneOf(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator();
        $validator->getFilteredArguments(
            function (#[IsOneOf(['a', 'b', 'c'])] string $oneof1): void {
            },
            [
                'oneof1' => 'd',
            ],
        );
    }
    public function testInvalidUuid(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator();
        $validator->getFilteredArguments(
            function (#[IsUuid] string $uuid1): void {
            },
            [
                'uuid1' => 'not-a-uuid',
            ],
        );
    }
    public function testInvalidRegExp(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator();
        $validator->getFilteredArguments(
            function (#[IsRegExpMatch('/^[a-z0-9_]+$/')] string $regexp1): void {
            },
            [
                'regexp1' => 'invalid value',
            ],
        );
    }
    public function testInvalidUrl(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator();
        $validator->getFilteredArguments(
            function (#[IsUrl] string $url1): void {
            },
            [
                'url1' => 'invalid url',
            ],
        );
    }
    public function testInvalidNotEmpty(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator();
        $validator->getFilteredArguments(
            function (#[IsNotEmpty] string $string1): void {
            },
            [
                'string1' => '',
            ],
        );
    }
    public function testIsDivisibleBy(): void
    {
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[IsDivisibleBy(3)] int $divisible1): void {
            },
            [
                'divisible1' => 9,
            ],
        );
        $this->assertSame(9, $arguments['divisible1']);
    }
    public function testIsDivisibleByFail(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[IsDivisibleBy(4)] int $divisible1): void {
            },
            [
                'divisible1' => 9,
            ],
        );
    }
    public function testIsGreaterThan(): void
    {
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[IsGreaterThan(10)] int $greater1): void {
            },
            [
                'greater1' => 11,
            ],
        );
        $this->assertSame(11, $arguments['greater1']);
    }
    public function testIsGreaterThanFail(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[IsGreaterThan(10)] int $greater1): void {
            },
            [
                'greater1' => 9,
            ],
        );
    }
    public function testIsGreaterThanOrEqual(): void
    {
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[IsGreaterThanOrEqual(10)] int $greater1): void {
            },
            [
                'greater1' => 10,
            ],
        );
        $this->assertSame(10, $arguments['greater1']);
    }
    public function testIsGreaterThanOrEqualFail(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[IsGreaterThanOrEqual(10)] int $greater1): void {
            },
            [
                'greater1' => 9,
            ],
        );
    }
    public function testIsLessThan(): void
    {
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[IsLessThan(10)] int $lessthan1): void {
            },
            [
                'lessthan1' => 9,
            ],
        );
        $this->assertSame(9, $arguments['lessthan1']);
    }
    public function testIsLessThanFail(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[IsLessThan(10)] int $lessthan1): void {
            },
            [
                'lessthan1' => 11,
            ],
        );
    }
    public function testIsLessThanOrEqual(): void
    {
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[IsLessThanOrEqual(10)] int $lessthanorequal1): void {
            },
            [
                'lessthanorequal1' => 10,
            ],
        );
        $this->assertSame(10, $arguments['lessthanorequal1']);
    }
    public function testIsLessThanOrEqualFail(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[IsLessThanOrEqual(10)] int $lessthanorequal1): void {
            },
            [
                'lessthanorequal1' => 11,
            ],
        );
    }
    public function testIpAddress(): void
    {
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[IsIpAddress] string $ip1, #[IsIpAddress] string $ip2): void {
            },
            [
                'ip1' => '127.0.0.1',
                'ip2' => '2001:db8::8a2e:370:7334',
            ],
        );
        $this->assertSame('127.0.0.1', $arguments['ip1']);
        $this->assertSame('2001:db8::8a2e:370:7334', $arguments['ip2']);
    }
    public function testIpAddressFail(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[IsIpAddress] string $ip1): void {
            },
            [
                'ip1' => '256.0.0.0',
            ],
        );
    }
    public function testIpAddressV6Fail(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[IsIpAddress] string $ip1): void {
            },
            [
                'ip1' => '2001:db8:a0b:12f0::::0:1',
            ],
        );
    }
    public function testAllAttributesMustBeClasses(): void
    {
        $this->expectException(ValidationFailedException::class);
        $validator = new Validator(flags: Validator::ALL_ATTRIBUTES_MUST_BE_CLASSES);
        $validator->getFilteredArguments(
            function ( 
                #[NotAClassName] // invalid
                int $parameter): void {
            },
            [
            ],
        );
    }
    public function testAllAttributesCanBeAnything(): void
    {
        $validator = new Validator(flags: ~Validator::ALL_ATTRIBUTES_MUST_BE_CLASSES);
        $arguments = $validator->getFilteredArguments(
            function ( 
                #[NotAClassName] // valid
                string $parameter): void {
            },
            [
                'parameter' => 'test',
            ],
        );
        $this->assertSame('test', $arguments['parameter']);
    }
    public function testSanitizedUuid(): void
    {
        $validator = new Validator();
        $value1 = $validator->getFilteredArguments(
            function (#[SanitizedUuid] string $uuid1): void {
            },
            [
                'uuid1' => 'not-a-uuid',
            ],
        );
        $value2 = $validator->getFilteredArguments(
            function (#[SanitizedUuid] string $uuid2): void {
            },
            [
                'uuid2' => '1a8e4cd9-85c0-45d4-9732-8f866c9e3f27',
            ],
        );
        $value3 = $validator->getFilteredArguments(
            function (#[SanitizedUuid(1)] string $uuid3): void {
            },
            [
                'uuid3' => '1a8e4cd9-85c0-45d4-9732-8f866c9e3f27',
            ],
        );
        $value4 = $validator->getFilteredArguments(
            function (#[SanitizedUuid(4)] string $uuid4): void {
            },
            [
                'uuid4' => '1a8e4cd9-85c0-45d4-9732-8f866c9e3f27',
            ],
        );
        $this->assertSame(null, $value1['uuid1']);
        $this->assertSame('1a8e4cd9-85c0-45d4-9732-8f866c9e3f27', $value2['uuid2']);
        $this->assertSame(null, $value3['uuid3']);
        $this->assertSame('1a8e4cd9-85c0-45d4-9732-8f866c9e3f27', $value4['uuid4']);
    }
    public function testSanitizedUrl(): void
    {
        $validator = new Validator();
        $value1 = $validator->getFilteredArguments(
            function (#[SanitizedUrl] string $url1): void {
            },
            [
                'url1' => 'invalid url',
            ],
        );
        $value2 = $validator->getFilteredArguments(
            function (#[SanitizedUrl] string $url2): void {
            },
            [
                'url2' => 'https://user_name:some_password@www.example.com:8080/path/to/resource.html?param1=value1&param2=value2#section1',
            ],
        );
        $this->assertSame(null, $value1['url1']);
        $this->assertSame('https://user_name:some_password@www.example.com:8080/path/to/resource.html?param1=value1&param2=value2#section1', $value2['url2']);
    }
    public function testValidationFailedException(): void
    {
        try {
            $validator = new Validator();
            $validator->getFilteredArguments(
                function (#[IsOneOf(['a', 'b', 'c'])] string $oneof1): void {},
                [
                    'oneof1' => 'd',
                ],
            );
            throw new ErrorException('ValidationFailedException is expected but was not thrown');
        } catch (ValidationFailedException $e) {
            $this->assertSame('oneof1', $e->getArgumentName());
            $this->assertSame('string', $e->getArgumentType());
            $this->assertSame('d', $e->getArgumentValue());
        }
    }
    public function testValidationFailedExceptionContext(): void
    {
        try {
            $validator = new Validator();
            $validator->getFilteredArguments(
                function (#[ArrayKeys(['name' => new SanitizedString, 'email' => new IsEmail])] array $user = []): void {
                },
                [
                    'user' => [
                        'name' => 'User name',
                        'email' => 'invalid_email.test',
                    ],
                ],
            );
            throw new ErrorException('ValidationFailedException is expected but was not thrown');
        } catch (ValidationFailedException $e) {
            $this->assertSame('user[email]', $e->getContext()->getPathAsString());
            $this->assertSame(ArrayKeys::class, $e->getContext()->getNodes()[0]->getType());
            $this->assertSame(IsEmail::class, $e->getContext()->getNodes()[1]->getType());
            $this->assertSame('user', $e->getContext()->getNodes()[0]->getName());
            $this->assertSame('email', $e->getContext()->getNodes()[1]->getName());
            $this->assertSame(['name' => 'User name', 'email' => 'invalid_email.test'], $e->getContext()->getNodes()[0]->getValue());
            $this->assertSame('invalid_email.test', $e->getContext()->getNodes()[1]->getValue());
        }
    }
    public function testNullIfEmpty(): void
    {
        $validator = new Validator();
        $value1 = $validator->getFilteredArguments(
            function (#[NullIfEmpty] string $emptyString, #[NullIfEmpty] string $emptyInt, #[NullIfEmpty] string $emptyArray, #[NullIfEmpty] string $emptyBool, #[NullIfEmpty] string $emptyFloat, ): void {
            },
            [
                'emptyString' => '',
                'emptyInt' => 0,
                'emptyArray' => [],
                'emptyBool' => false,
                'emptyFloat' => 0.0,
            ],
        );
        $this->assertSame(null, $value1['emptyString']);
        $this->assertSame(null, $value1['emptyInt']);
        $this->assertSame(null, $value1['emptyArray']);
        $this->assertSame(null, $value1['emptyBool']);
        $this->assertSame(null, $value1['emptyFloat']);
    }
    public function testReplace(): void
    {
        $validator = new Validator();
        $value1 = $validator->getFilteredArguments(
            function (#[Replace('a', 'b')] string $string1, #[Replace('a', 'b', 'i')] string $string2, #[Replace('a', 'b')] string $string3, ): void {
            },
            [
                'string1' => 'abac',
                'string2' => 'Abac',
                'string3' => 'Abac',
            ],
        );
        $this->assertSame('bbbc', $value1['string1']);
        $this->assertSame('bbbc', $value1['string2']);
        $this->assertSame('Abbc', $value1['string3']);
    }
    public function testCustom(): void
    {
        if (\PHP_VERSION_ID < 80500) {
            $this->markTestSkipped('Callable attribute arguments require PHP 8.5+');
        }
        $validator = new Validator();
        $value1 = $validator->getFilteredArguments(
            function (
                #[Custom(static function(string $param) { return sprintf('"%s"', $param); })]
                string $string1
            ): void {},
            [
                'string1' => 'abac',
            ],
        );
        $this->assertSame('"abac"', $value1['string1']);
    }
    public function testCustomWithInvalidArgument(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $validator = new Validator();
        $value1 = $validator->getFilteredArguments(
            function (
                #[Custom('non-callable-string')]
                string $string1
            ): void {},
            [
                'string1' => 'abac',
            ],
        );
    }
    public function testTruncateAt(): void
    {
        $validator = new Validator();
        $value1 = $validator->getFilteredArguments(
            function (
                #[TruncateAt(2)]
                string $string1,
                #[TruncateAt(4)]
                string $string2,
                #[TruncateAt(0)]
                string $string3,
            ): void {},
            [
                'string1' => 'abac',
                'string2' => 'cd',
                'string3' => 'efg',
            ],
        );
        $this->assertSame('ab', $value1['string1']);
        $this->assertSame('cd', $value1['string2']);
        $this->assertSame('', $value1['string3']);
    }
    public function testInvalidTruncateAt(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $validator = new Validator();
        $value1 = $validator->getFilteredArguments(
            function (
                #[TruncateAt(-2)]
                string $string1,
            ): void {},
            [
                'string1' => 'abac',
            ],
        );
    }

    /**
     * String filters with a nullable and a non-nullable parameter, a scalar input and its result, and a string input and its result.
     */
    public static function stringFilterProvider(): array
    {
        $uuid = '0b0a3c2e-6f1d-4c8a-9b7e-2d5f8e1a4c3b';
        return [
            'Trim' => [
                fn(#[Trim] ?string $q = null) => null,
                fn(#[Trim] string $q = 'ok') => null,
                42, '42', '  text  ', 'text',
            ],
            'TruncateAt' => [
                fn(#[TruncateAt(2)] ?string $q = null) => null,
                fn(#[TruncateAt(2)] string $q = 'ok') => null,
                425, '42', 'text', 'te',
            ],
            'RegExp' => [
                fn(#[RegExp('/^(\\d+)/', 1)] ?string $q = null) => null,
                fn(#[RegExp('/^(\\d+)/', 1)] string $q = 'ok') => null,
                42, '42', '7 days', '7',
            ],
            'Replace' => [
                fn(#[Replace('\\s+', ' ')] ?string $q = null) => null,
                fn(#[Replace('\\s+', ' ')] string $q = 'ok') => null,
                42, '42', "a \t b", 'a b',
            ],
            'UnsafeString' => [
                fn(#[UnsafeString] ?string $q = null) => null,
                fn(#[UnsafeString] string $q = 'ok') => null,
                42, '42', '<p>', '<p>',
            ],
            'SanitizedUuid' => [
                fn(#[SanitizedUuid(4)] ?string $q = null) => null,
                fn(#[SanitizedUuid(4)] string $q = 'ok') => null,
                42, null, $uuid, $uuid,
            ],
        ];
    }
    #[DataProvider('stringFilterProvider')]
    public function testStringFilterInputs(callable $nullable, callable $withDefault, mixed $scalar, ?string $expectedFromScalar, string $string, string $expectedFromString): void
    {
        $validator = new Validator();
        $filtered = fn(callable $handler, array $arguments): mixed => $validator->getFilteredArguments($handler(...), $arguments)['q'];

        // Missing input and arrays become null, so the parameter's default applies.
        // A missing value is filtered as its default, so the defaults here pass every filter unchanged.
        $this->assertNull($filtered($nullable, []));
        $this->assertSame('ok', $filtered($withDefault, []));
        $this->assertNull($filtered($nullable, ['q' => ['x']]));
        $this->assertSame('ok', $filtered($withDefault, ['q' => ['x']]));

        // Other scalars are read as strings.
        $this->assertSame($expectedFromScalar, $filtered($nullable, ['q' => $scalar]));
        $this->assertSame($expectedFromString, $filtered($nullable, ['q' => $string]));
    }
    public function testDefaultValueAfterTrimWithMissingInput(): void
    {
        $validator = new Validator();
        $arguments = $validator->getFilteredArguments(
            function (#[Trim, DefaultValue('default')] string $trim1): void {
            },
            [],
        );
        $this->assertSame('default', $arguments['trim1']);
    }

    public static function rejectingAttributeProvider(): array
    {
        $attributes = [
            'IsBool' => new IsBool(),
            'IsBoolean' => new IsBoolean(),
            'IsDivisibleBy' => new IsDivisibleBy(3),
            'IsEmail' => new IsEmail(),
            'IsFloat' => new IsFloat(),
            'IsGreaterThan' => new IsGreaterThan(10),
            'IsGreaterThanOrEqual' => new IsGreaterThanOrEqual(10),
            'IsInt' => new IsInt(),
            'IsInteger' => new IsInteger(),
            'IsIpAddress' => new IsIpAddress(),
            'IsLessThan' => new IsLessThan(0),
            'IsLessThanOrEqual' => new IsLessThanOrEqual(0),
            'IsNotEmpty' => new IsNotEmpty(),
            'IsOneOf' => new IsOneOf(['a', 'b']),
            'IsRegExpMatch' => new IsRegExpMatch('/^a+$/'),
            'IsUrl' => new IsUrl(),
            'IsUuid' => new IsUuid(4),
        ];
        // request input that each attribute must reject: missing, an array (?x[]=1), a wrong scalar
        $inputs = ['null' => null, 'array' => ['1'], 'scalar' => 'xyz'];
        $cases = [];
        foreach ($attributes as $name => $attribute) {
            foreach ($inputs as $label => $input) {
                if ($name === 'IsNotEmpty' && $label !== 'null') {
                    continue; // a non-empty array or string is valid for IsNotEmpty
                }
                $cases["{$name} with {$label}"] = [$attribute, $input];
            }
        }
        return $cases;
    }
    #[DataProvider('rejectingAttributeProvider')]
    public function testIsAttributesRejectInvalidInputWithoutErrors(ValidatorAttributeInterface $attribute, mixed $input): void
    {
        // F4 turns every PHP warning into an ErrorException, so a warning here must fail the test
        set_error_handler(static function (int $errno, string $errstr): never {
            throw new ErrorException($errstr, 0, $errno);
        });
        try {
            $attribute->getFilteredValue($input, new ValidationContext());
            $this->fail('Expected a ValidationFailedException');
        } catch (ValidationFailedException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        } finally {
            restore_error_handler();
        }
    }
    public function testScalarInputIsMatchedAsString(): void
    {
        $context = new ValidationContext();
        $this->assertSame(123, (new IsRegExpMatch('/^\d+$/'))->getFilteredValue(123, $context));
        $this->assertSame(
            '20000000-0000-4000-8000-000000000001',
            (new IsUuid(4))->getFilteredValue('20000000-0000-4000-8000-000000000001', $context),
        );
    }
    public function testMissingNestedKeyFailsValidationWithItsPath(): void
    {
        $validator = new Validator();
        try {
            $validator->getFilteredArguments(
                function (
                    #[ArrayOf(new ArrayKeys([
                        'title' => new Trim(),
                        'dueOn' => new IsRegExpMatch('/^\d{4}-\d{2}-\d{2}$/'),
                    ]))]
                    array $tasks = [],
                ): void {},
                ['tasks' => [['title' => 'Draft']]],
            );
            $this->fail('Expected a ValidationFailedException');
        } catch (ValidationFailedException $exception) {
            $this->assertSame('tasks[0][dueOn]', $exception->getContext()->getPathAsString());
            $this->assertSame('null did not match regular expression', $exception->getMessage());
        }
    }
    public function testIsDivisibleByAcceptsIntegerStrings(): void
    {
        $this->assertSame('9', (new IsDivisibleBy(3))->getFilteredValue('9', new ValidationContext()));
    }
    public function testIsDivisibleByRejectsDecimalStrings(): void
    {
        $this->expectException(ValidationFailedException::class);
        $this->expectExceptionMessage("'1.5' is not divisible by 3");
        (new IsDivisibleBy(3))->getFilteredValue('1.5', new ValidationContext());
    }
    public function testIsDivisibleByRejectsZeroDivisor(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new IsDivisibleBy(0);
    }
    public function testComparisonMessagesNameTheTarget(): void
    {
        try {
            (new IsGreaterThan(10))->getFilteredValue(5, new ValidationContext());
            $this->fail('Expected a ValidationFailedException');
        } catch (ValidationFailedException $exception) {
            $this->assertSame("'5' is not greater than 10", $exception->getMessage());
        }
    }
}
