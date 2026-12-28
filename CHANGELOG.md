# Changelog

All notable changes to `colinodell/json5` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](http://keepachangelog.com/) principles.

## [Unreleased][unreleased]

### Fixed
 - Fixed a leading byte order mark, Unicode space separators, U+2028 and U+2029 being rejected as whitespace, and U+2028/U+2029 not ending inline comments

## [3.1.1] - 2026-12-12

This release fixes several cases where invalid JSON5 was accepted or decoded incorrectly. Input that was previously accepted by mistake now throws a `SyntaxError` (see **Fixed** below).

### Changed
 - Raised PHPStan from level 5 to max (#43)

### Fixed
 - Fixed unescaped carriage returns being accepted inside strings; they now throw a `SyntaxError`, since JSON5 only allows unescaped U+2028 and U+2029 line terminators (#43)
 - Fixed unpaired surrogate escapes in unquoted keys (e.g. `{a\uD800: 1}`) being silently dropped from the key instead of throwing a `SyntaxError` (#43)
 - Fixed `\uXXXX` escapes in unquoted keys accepting characters that are not valid in identifiers (e.g. `{a\u0020b: 1}` or an escaped emoji); these now throw a `SyntaxError`, as JSON5 requires (#43)
 - Fixed a trailing `0` after a complete value (e.g. `[1] 0`) being silently ignored instead of throwing a `SyntaxError` (#43)
 - Fixed keys starting with a NUL character throwing an `Error` instead of a `SyntaxError` when decoding to objects (#43)
 - Fixed precision loss when decoding large negative hexadecimal numbers; the negative hex form of `PHP_INT_MIN` now decodes to an int, like its decimal form (#43)

## [3.1.0] - 2026-12-12

This release fixes a denial-of-service vulnerability (GHSA-3xg7-cw94-2qmp): parsing time grew quadratically with the size of JSON5 input. It also starts rejecting input that is not valid UTF-8 (see **Changed** below).

### Added
 - Added support for the remaining JSON5 string escape sequences: `\0`, `\v`, `\xHH`, characters that escape to themselves (e.g. `\a` is `a`), and line continuations with U+2028/U+2029 (#37, #38, #39)
 - Added a security policy for privately reporting vulnerabilities through GitHub (3d8d6ba, #41)
 - Added PHP 8.4 and 8.5 to the tested versions (#30, #35)

### Changed
 - Input that is not valid UTF-8 is now rejected with a `SyntaxError` ("Malformed UTF-8 characters, possibly incorrectly encoded"), matching `json_decode()`. Earlier versions parsed it byte-for-byte, including treating a lone `0xA0` byte as a non-breaking space (#40)
 - Excluded `phpcs.xml.dist` and `phpstan.neon.dist` from release archives (#28)
 - Upgraded to PHPStan 2.0 at level 5 (#30)
 - Allowed Symfony 8 components as development dependencies (#36)

### Fixed
 - Fixed parsing time growing quadratically with input size, which allowed a denial of service via large JSON5 documents (GHSA-3xg7-cw94-2qmp, #40)
 - Fixed a backslash at the end of the input throwing a `TypeError` instead of a `SyntaxError` (#38, #39)
 - Fixed the Composer install command in the README so it can be copied and run directly (#29)

## [3.0.0] - 2024-02-09

You should not notice any breaking changes in this release unless you were using named parameters, or ignoring argument types defined in docblocks.

### Changed
 - Renamed function parameters to match `json_decode()`'s signature
   - `$source` is now `$json`
   - `$options` is now `$flags`
 - Added explicit `mixed` return type to match `json_decode()`
 - Added proper types to all parameters and return values of `SyntaxError`
 - Renamed two arguments in the `SyntaxError`'s constructor:
   - `$linenumber` is now `$lineNumber`
   - `$columnNumber` is now `$column`

### Removed
 - Removed support for PHP 7.x (8.0+ is now required)

## [2.3.0] - 2022-12-27

### Added
 - Added parameter and return types matching the existing docblocks

### Fixed
 - Fixed missing `@throws` docblocks needed for PhpStorm to recognize exceptions (#21)

## [2.2.2] - 2022-02-21

### Fixed
 - Fixed "small" integers always being cast to strings when `JSON_BIGINT_AS_STRING` is set (#17)
 - Fixed exceptions not being thrown when invalid UTF-16 escape sequences are encountered in strings

## [2.2.1] - 2021-11-06
### Fixed
 - Fixed exceptions always being thrown on PHP 7.3+ when parsing valid JSON5 with `JSON_THROW_ON_ERROR` explicitly set to true (#15)

## [2.2.0] - 2020-11-29
### Added
 - Added support for PHP 8.0

### Removed
 - Removed support for PHP 5.6 and 7.0

## [2.1.0] - 2019-03-28
### Added
 - Added `.phpstorm.meta.php` for better code completion
 - Added several tiny micro-optimizations

### Removed
 - Removed support for PHP 5.4 and 5.5

## [2.0.0] - 2018-09-20
### Added
 - Added a polyfill for class `\JsonException` (added in PHP 7.3)
 - Added a polyfill for constant `JSON_THROW_ON_ERROR`
### Changed
 - The `SyntaxError` class now extends from `\JsonException`

## [1.0.5] - 2018-09-20
### Fixed
 - Fixed exceptions not being thrown for incomplete objects/arrays

## [1.0.4] - 2018-01-14
### Changed
 - Modified the internal pointer and string manipulations to use bytes instead of characters for better performance (#4)

## [1.0.3] - 2018-01-14
### Fixed
 - Fixed check for PHP 7+

## [1.0.2] - 2018-01-14
This release contains massive performance improvements of 98% or more, especially for larger JSON inputs!

### Added
 - On PHP 7.x: parser will try using `json_decode()` first in case normal JSON is given, since this function is much faster (#1)

### Fixed
 - Fixed multiple performance issues (#1)
 - Fixed bug where `JSON_OBJECT_AS_ARRAY` was improperly taking priority over `assoc` in some cases

## [1.0.1] - 2017-11-11
### Removed
 - Removed accidentally-public constant

## 1.0.0 - 2017-11-11
### Added
 - Initial commit

[unreleased]: https://github.com/colinodell/json5/compare/v3.1.1...HEAD
[3.1.1]: https://github.com/colinodell/json5/compare/v3.1.0...v3.1.1
[3.1.0]: https://github.com/colinodell/json5/compare/v3.0.0...v3.1.0
[3.0.0]: https://github.com/colinodell/json5/compare/v2.3.0...v3.0.0
[2.3.0]: https://github.com/colinodell/json5/compare/v2.2.2...v2.3.0
[2.2.2]: https://github.com/colinodell/json5/compare/v2.2.1...v2.2.2
[2.2.1]: https://github.com/colinodell/json5/compare/v2.2.0...v2.2.1
[2.2.0]: https://github.com/colinodell/json5/compare/v2.1.0...v2.2.0
[2.1.0]: https://github.com/colinodell/json5/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/colinodell/json5/compare/v1.0.5...v2.0.0
[1.0.5]: https://github.com/colinodell/json5/compare/v1.0.4...v1.0.5
[1.0.4]: https://github.com/colinodell/json5/compare/v1.0.3...v1.0.4
[1.0.3]: https://github.com/colinodell/json5/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/colinodell/json5/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/colinodell/json5/compare/v1.0.0...v1.0.1
