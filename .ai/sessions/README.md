# Collaborator Session Recording

To record collaborator sessions automatically whenever you run `git pull` / `git merge`:

```sh
cp .ai/hooks/post-merge .git/hooks/post-merge
chmod +x .git/hooks/post-merge
```

Each `git pull` will append a pull/sync entry to `.ai/sessions/pull-history.log` and remind you to read `.ai/SESSION_MEMORY.md` before starting your AI agent session.
