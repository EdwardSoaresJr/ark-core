## Summary

What operational change does this make?

## Core boundary

- [ ] This works on a stock self-hosted install, or it is clearly a Hosted ARK integration behind configuration
- [ ] No secrets, shop data, or licensed labor-guide data are included
- [ ] `.env` was not committed

## Test plan

- [ ] `bash scripts/local-ci.sh pr origin/main` or the relevant Pest filter
- [ ] Local `gitleaks` result recorded when GitHub `gitleaks` cannot run
- [ ] Documentation updated when the install or configuration path changed
