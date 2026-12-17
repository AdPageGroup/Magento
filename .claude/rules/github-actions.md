---
paths:
  - ".github/**"
---

# GitHub Actions

Applies to every workflow in `.github/workflows/` and every action in `.github/actions/`. Bastion's code
scan (ISO 27001) reports each break of these rules as a high finding.

- **Pin every action to a full commit SHA**, with the version as a comment:
  `uses: actions/checkout@11d5960a326750d5838078e36cf38b85af677262 # v4.4.0`. Never a tag (`@v4`) or a
  branch (`@main`, `@master`): the owner can move those to other code. Look the SHA up with
  `gh api repos/<owner>/<repo>/commits/<tag> -q .sha`. Local actions (`./.github/actions/...`) are paths
  and need no pin.
- **Dependabot keeps the pins current** (`.github/dependabot.yml`, ecosystem `github-actions`). To upgrade,
  merge its PR or pin the new SHA; never go back to a tag.
- **Never put user-controlled `${{ }}` values straight into `run:`**: `github.event.*` (inputs, titles,
  bodies, branch names), `inputs.*`, `github.head_ref`. Pass them through `env:` and quote them:

  ```yaml
  env:
    VERSION: ${{ github.event.inputs.version }}
  run: kubectl set image deployment/web "web=ghcr.io/adpagegroup/web:${VERSION}"
  ```

- **Give a reusable workflow only the secrets it uses**, by name. No `secrets: inherit`.
