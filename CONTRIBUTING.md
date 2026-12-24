# Contributing

This project follows the [umpty handbook](https://github.com/umpty/handbook). Read `process.md` there before the first change.

```sh
make check
```

runs the lint, tests and audit of CI. `make fmt` formats. `make serve` runs the program on `http://localhost:8000`. Its server sends the files of `public/` as a web server does, but it also runs every `.php` file there and sends a file whose name starts with a dot, which Apache and the nginx rules of the README refuse. A change is ready when `make check` passes.

## Requirements

- PHP in the version pinned in `.php-version`, with the extensions in `composer.json`
- [Composer](https://getcomposer.org) 2.11 or newer
- The [PCOV](https://github.com/krakjoe/pcov) or [Xdebug](https://xdebug.org) extension, for coverage
- make and jq
- `make setup` installs the rest
- A normal user: the tests check permissions, which root does not have

## Layout

| Path | Holds |
|---|---|
| `public/index.php` | The only entry point of the web. Every PHP since 7.0 can read it, so an old one gets a message |
| `src/Platform/` | What every application of this kind needs: requests, markup, the database, updates. Owned by the template |
| `src/` | The program |
| `var/` | Everything of the user. Ignored by Git and in no archive |

## Rules an update depends on

- **No runtime dependency.** A clone has no `vendor/`. `make lint` refuses one.
- **No file is found by listing a directory.** An unpacked archive leaves the files of earlier versions behind.
- **The version is in `src/Version.php`.** The pull request of a release changes it. `make build` refuses another one.
- **`Release::prepare` and `Web::run` keep their parameters.** The previous version of `public/index.php` may still call them.
- **A step in `src/Schema.php` never changes once it was released,** and uses PDO and nothing else of the program.
- **A renamed setting goes into `Config::RENAMED`.** The program renames it in the file of the user.
- **A page links a file of `public/` with `?v=` and the version.** Only such an address is kept by browsers, for a year, and a new version asks again. `assertShows` in the tests refuses a link without it.

After the release of a new format, before the next change to it, run `make fixture`. It keeps an installation of that format in `tests/fixtures/`, and the upgrade test opens every one of them. The test fails when an earlier format has none: make it in a checkout of the release that wrote that format.
