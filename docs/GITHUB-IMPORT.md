# Import P0 into GitHub

Create the public repository `Trademinator/telegram-protocol`. Leave GitHub's
README, license and .gitignore initialization unchecked because this archive
already includes them. The private `telegram-proxy` repository is a later step.

GitHub does not unpack an uploaded tarball into source files. Extract the
archive locally, then push the extracted contents. Run these commands from the
directory containing the downloaded archive:

```sh
tar -xzf trademinator-telegram-protocol-P0.tar.gz
cd telegram-protocol
git init -b main
git add .
git commit -m "Initialize Telegram protocol package foundation (P0)"
git remote add origin git@github.com:Trademinator/telegram-protocol.git
git push -u origin main
```

Use the repository URL provided by GitHub if you create it under a different
owner or use HTTPS authentication. `git add .` includes the required dotfiles,
especially `.github/workflows/ci.yml`; do not upload only the visible files.

Alternatively, extract and use GitHub's file uploader to place the files in
the repository root, preserving directory structure and dotfiles. Do not place
the outer `telegram-protocol/` folder one level below the repository root.

After upload, inspect the Actions tab. CI runs checks on PHP 8.3, 8.4 and 8.5.
This handoff does not create a GitHub repository, push code, tag a release or
publish to Packagist. Start P1 after the baseline CI is green.
