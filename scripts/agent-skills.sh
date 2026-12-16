#!/usr/bin/env bash
# Default: verify. --link creates missing local entries without replacing anything.
set -euo pipefail
cd "$(dirname "$0")/.."
mode=${1:-check}
case "$mode" in
  check|--link) ;;
  *) echo "Usage: $0 [check|--link]" >&2; exit 2 ;;
esac
shared=.agents/skills
claude=.claude/skills
backend=koristay-backend/.claude/skills
count=0
fail() { echo "$*" >&2; exit 1; }

# Git Bash copies on "ln -s", so use a junction there.
link() {
  case "$(uname -s)" in
    MINGW*|MSYS*) cmd //c mklink //J "$(cygpath -wa "$2")" "$(cygpath -wa "$1")" >/dev/null ;;
    *) ln -srT "$1" "$2" ;;
  esac
}

connect() {
  local src=$1 dst=$2
  [[ -f "$src/SKILL.md" ]] || fail "Missing source: $src/SKILL.md"
  git check-ignore -q "$dst" || fail "Local destination must be ignored: $dst"
  if [[ "$mode" == --link && ! -e "$dst" && ! -L "$dst" ]]; then
    mkdir -p "$(dirname "$dst")"
    link "$src" "$dst"
  fi
  [[ "$src/SKILL.md" -ef "$dst/SKILL.md" ]] || fail "Missing or conflicting link: $dst -> $src"
  count=$((count+1))
}

for name in frontend-architecture frontend-performance frontend-tenant-safety seo-standards villa-template; do
  connect "$shared/$name" "$claude/$name"
done

# Private and framework skills are optional on a new checkout.
for name in anti-slop api-contract database-design booking-rules permissions tenant-safety \
            laravel-best-practices testing-best-practices deploying-to-cloud infer-conventions tailwindcss-development; do
  src=$backend/$name
  if [[ $name == anti-slop || $name == api-contract ]]; then src=$claude/$name; fi
  if [[ -d "$src" || -L "$shared/$name" || -e "$shared/$name" ]]; then
    connect "$src" "$shared/$name"
  fi
done

# Only import explicitly selected skill directories from a trusted local installation.
for name in nuxt-ui nuxtjs-seo supabase-postgres-best-practices; do
  dst=$shared/$name
  if [[ -n "${KORISTAY_SKILLS_HOME:-}" ]]; then
    src=$KORISTAY_SKILLS_HOME/$name
    [[ -f "$src/SKILL.md" ]] || fail "Missing source: $src/SKILL.md"
    git check-ignore -q "$dst" || fail "Not ignored: $dst"
    if [[ "$mode" == --link && ! -e "$dst" && ! -L "$dst" ]]; then
      cp -RT "$src" "$dst"
    fi
    diff -qr "$src" "$dst" || fail "Local skill differs: $dst"
  fi
  if [[ -e "$dst" || -L "$claude/$name" ]]; then connect "$dst" "$claude/$name"; fi
done
echo "Verified $count skill links."
