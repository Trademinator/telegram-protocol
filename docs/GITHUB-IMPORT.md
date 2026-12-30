# Apply P1 to the repository

Repository: `Trademinator/telegram-protocol`. P1 was developed against P0 commit
`fe5a283e0addbd23ce5a8f8507d916a5d4769d45`.

For the existing P0 checkout, use the incremental patch from the repository root
(adjust the path to the downloaded patch):

```sh
git switch -c p1-transport-foundation
git apply --check /path/to/trademinator-telegram-protocol-P1.patch
git apply /path/to/trademinator-telegram-protocol-P1.patch
composer install
composer check
git add .
git commit -m "Implement transport protocol foundation (P1)"
git push -u origin p1-transport-foundation
```

Open a pull request into `main` and inspect GitHub Actions for PHP 8.3, 8.4 and
8.5 before merging. If patch checking fails, inspect the local changes and base
revision rather than forcing the patch.

The complete archive is an alternative for a fresh checkout/import. Extract
`trademinator-telegram-protocol-P1.tar.gz`; its `telegram-protocol/` directory
contains the repository root, including dotfiles, tests and lockfile. GitHub does
not unpack an uploaded tarball into source files. Preserve directory structure
and place contents at the repository root, not one level below it.

The archive excludes Git history, dependencies and caches. This handoff does not
push GitHub changes, tag a release or publish to Packagist. Proxy application,
Client and Server integration belong to their separate projects.
