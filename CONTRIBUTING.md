# Contributing

Thanks for helping with Imagex! Bug reports and ideas are welcome as [issues](https://github.com/timnarr/kirby-imagex/issues). For larger changes, please open an issue first, so we can agree on the approach before you write the code.

## Setup
You need PHP 8.4.1+ with the GD extension. The plugin itself supports PHP 8.3, but PHPUnit 13 needs 8.4.1.

```
git clone https://github.com/timnarr/kirby-imagex.git
cd kirby-imagex
composer install    # also installs the Git hooks
composer test
```

The Git hooks fix the code style of staged PHP files before each commit (`pre-commit`) and run the tests before each push (`pre-push`). Skip them once with `LEFTHOOK=0`.

## Pull Requests
- Branch off `main`, e.g. `feature/sizes-option` or `fix/preload-media`, and open the pull request against `main`. CI runs the tests on PHP 8.4–8.6 and a syntax check on 8.3.
- Run `composer check` (lint and tests, like CI) before you push. `composer lint:fix` fixes the code style.
- Add tests for every change in behavior. A bug fix gets a test that fails without the fix.

## Commits
Commit messages follow [Conventional Commits](https://www.conventionalcommits.org/): `feat:`, `fix:`, `refactor:`, `test:`, `docs:`, `chore:`. Mark breaking changes with `!`, e.g. `feat!: default srcsetInImg to false`. Write the description in the imperative: "add", not "added".

## Docs
Docs are part of the change:

- **CHANGELOG.md:** add an entry under `[Unreleased]`, in `Added`, `Changed` or `Fixed`. Start breaking changes with `**Breaking:**` and describe the migration.
- **README.md:** update the guides and the reference tables when options or output change. The HTML in the examples is real output of the snippet, with shortened URLs (`/media/…/`), so render it again instead of editing it by hand.
- **docs/examples:** update the examples that show the changed output.

Everything in the repository is written in English.
