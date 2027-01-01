#!/bin/bash
###############################################################################
# Link a local Joomla site to the Ramblers Tools git repositories
#
# Every extension in every repository under GIT_ROOT (ra-*) is found from its
# manifest, and the folder Joomla installed it in is replaced by a symlink to
# the repository, so the site runs whatever branch is checked out:
#   components   administrator/components/com_x, components/com_x, media/...
#   modules      modules/mod_x (or administrator/modules)
#   plugins      plugins/<group>/<element>, including plugins inside a component
#   libraries    libraries/<name>
#   templates    templates/<name> or administrator/templates/<name>, and media
# Packages need nothing.
#
# Component manifests: Joomla looks for com_x.xml's manifest (x.xml) in the
# administrator folder. Rather than a symlink, which is not always followed,
# the manifest is copied there once and listed in .gitignore so it is never
# released. Its version goes stale, which doesn't matter on a development site.
# Copies that git tracks are reported, never changed.
#
# Usage:
#   ./setup-joomla-symlinks.sh                  dry run: shows what it would do
#   sudo ./setup-joomla-symlinks.sh --apply     does it (/html belongs to www-data)
#   options: --all   also link extensions that aren't installed on the site
#            --only ra-sso[,ra-tools]   only these repositories
#
# Installed folders that are replaced are moved to BACKUP_ROOT, not deleted.
# Language files stay as installed in Joomla's language folders.
#
# Settings can be overridden from the environment:
#   HTML_ROOT=/html GIT_ROOT=/git BACKUP_ROOT=/var/tmp/joomla-symlinks-backup-<date>
#
# 21/12/26 Claude rewritten for the Linux development machine, all products, as a
#          dry run by default (the earlier copies were per product, with MAMP paths)
###############################################################################

set -euo pipefail

HTML_ROOT="${HTML_ROOT:-/html}"
GIT_ROOT="${GIT_ROOT:-/git}"
BACKUP_ROOT="${BACKUP_ROOT:-/var/tmp/joomla-symlinks-backup-$(date +%Y%m%d-%H%M%S)}"

APPLY=0
ALL=0
ONLY=""
while [ $# -gt 0 ]; do
    case "$1" in
        --apply) APPLY=1 ;;
        --all) ALL=1 ;;
        --only) ONLY="${2:-}"; shift ;;
        -h|--help) sed -n '2,36p' "$0"; exit 0 ;;
        *) echo "Unknown option: $1 (see --help)" >&2; exit 2 ;;
    esac
    shift
done

RED='\033[0;31m'; GREEN='\033[0;32m'; YELLOW='\033[1;33m'; BLUE='\033[0;34m'; GREY='\033[0;90m'; NC='\033[0m'

[ -d "$HTML_ROOT" ] || { echo -e "${RED}Joomla site not found at $HTML_ROOT${NC}" >&2; exit 1; }
[ -f "$HTML_ROOT/configuration.php" ] || { echo -e "${RED}$HTML_ROOT has no configuration.php: is it a Joomla site?${NC}" >&2; exit 1; }
[ -d "$GIT_ROOT" ] || { echo -e "${RED}Repositories not found at $GIT_ROOT${NC}" >&2; exit 1; }
command -v php >/dev/null || { echo -e "${RED}php is needed to read the manifests${NC}" >&2; exit 1; }
if [ "$APPLY" = 1 ] && [ "$(id -u)" != 0 ]; then
    echo -e "${RED}--apply changes $HTML_ROOT, which belongs to www-data: run it with sudo${NC}" >&2
    exit 1
fi

# ---------------------------------------------------------------------------
# Find every extension from its manifest. Prints one line per action:
#   LINK|<path under HTML_ROOT>|<source folder>|<repo>|<description>
#   MANIFEST|<repo>|<manifest>|<copy in the administrator folder>
#   NOTE|<repo>|<text>
# ---------------------------------------------------------------------------
plan() {
    php -d display_errors=stderr -r '
        [$gitRoot, $only] = [$argv[1], $argv[2]];
        $wanted = $only === "" ? null : array_filter(array_map("trim", explode(",", $only)));
        $skipDirs = [".git", ".github", "node_modules", "vendor", "dist", "build", "tests", "docs", "nbproject",
            "language", "languages", "forms", "sql", "presets", "updates", "tmpl", "src", "layouts", "assets",
            "media", "services", "fields", "helpers", "html", "inc", "css", "js", "images",
            "administrator", "admin", "site"];
        $out = [];
        $line = function (string ...$parts) use (&$out) { $out[] = implode("|", $parts); };
        $attr = fn($node, string $name) => $node === null ? "" : trim((string) ($node[$name] ?? ""));

        foreach (glob($gitRoot . "/ra-*", GLOB_ONLYDIR) as $repo) {
            $repoName = basename($repo);
            if (!is_dir($repo . "/.git") || ($wanted !== null && !in_array($repoName, $wanted, true))) {
                continue;
            }
            // Manifests: every .xml outside the folders that never hold one, plus a component manifest
            // kept in its administrator folder when there is none beside it
            $files = [];
            $walk = function (string $dir, int $depth) use (&$walk, &$files, $skipDirs) {
                if ($depth > 6) {
                    return;
                }
                foreach (scandir($dir) as $name) {
                    if ($name === "." || $name === "..") {
                        continue;
                    }
                    $path = $dir . "/" . $name;
                    if (is_dir($path) && !is_link($path)) {
                        if (!in_array($name, $skipDirs, true)) {
                            $walk($path, $depth + 1);
                        }
                    } elseif (substr($name, -4) === ".xml") {
                        $files[] = $path;
                    }
                }
            };
            $walk($repo, 0);
            foreach (glob($repo . "/com_*", GLOB_ONLYDIR) as $comDir) {
                $name = substr(basename($comDir), 4);
                if (!is_file($comDir . "/" . $name . ".xml") && is_file($comDir . "/administrator/" . $name . ".xml")) {
                    $files[] = $comDir . "/administrator/" . $name . ".xml";
                }
            }

            foreach ($files as $file) {
                $xml = @simplexml_load_file($file);
                if ($xml === false || $xml->getName() !== "extension") {
                    continue;
                }
                $type = $attr($xml, "type");
                $dir = dirname($file);
                $client = $attr($xml, "client");
                $element = trim((string) ($xml->element ?? ""));

                if ($type === "component") {
                    $comDir = basename($dir) === "administrator" ? dirname($dir) : $dir;
                    $com = basename($comDir);
                    if (strpos($com, "com_") !== 0) {
                        continue;
                    }
                    $adminFolder = $attr($xml->administration->files ?? null, "folder") ?: "administrator";
                    $siteFolder = $attr($xml->files ?? null, "folder");
                    if (is_dir($comDir . "/" . $adminFolder)) {
                        $line("LINK", "administrator/components/" . $com, $comDir . "/" . $adminFolder, $repoName, $com . " administrator");
                    }
                    if ($siteFolder !== "" && is_dir($comDir . "/" . $siteFolder)) {
                        $line("LINK", "components/" . $com, $comDir . "/" . $siteFolder, $repoName, $com . " site");
                    }
                    $mediaDest = $attr($xml->media ?? null, "destination");
                    $mediaFolder = $attr($xml->media ?? null, "folder");
                    if ($mediaDest !== "" && $mediaFolder !== "" && is_dir($comDir . "/" . $mediaFolder)) {
                        $line("LINK", "media/" . $mediaDest, $comDir . "/" . $mediaFolder, $repoName, $com . " media");
                    }
                    // The manifest beside the component folders: copy it into the administrator folder
                    if (basename($dir) !== "administrator" && is_dir($comDir . "/" . $adminFolder)) {
                        $line("MANIFEST", $repoName, $file, $comDir . "/" . $adminFolder . "/" . basename($file));
                    }
                } elseif ($type === "module") {
                    $name = $element !== "" ? $element : basename($file, ".xml");
                    $base = $client === "administrator" ? "administrator/modules/" : "modules/";
                    $line("LINK", $base . $name, $dir, $repoName, "module " . $name);
                } elseif ($type === "plugin") {
                    $group = $attr($xml, "group");
                    $name = $element;
                    foreach ([$xml->files->filename ?? [], $xml->files->folder ?? []] as $nodes) {
                        foreach ($nodes as $node) {
                            if ($name === "" && $attr($node, "plugin") !== "") {
                                $name = $attr($node, "plugin");
                            }
                        }
                    }
                    if ($group === "" || $name === "") {
                        $line("NOTE", $repoName, "can not tell where " . substr($file, strlen($gitRoot) + 1) . " installs (no group or element)");
                        continue;
                    }
                    $line("LINK", "plugins/" . $group . "/" . $name, $dir, $repoName, "plugin " . $group . "/" . $name);
                } elseif ($type === "library") {
                    $name = trim((string) ($xml->libraryname ?? "")) ?: $element;
                    if ($name !== "") {
                        $line("LINK", "libraries/" . $name, $dir, $repoName, "library " . $name);
                    }
                } elseif ($type === "template") {
                    $name = $element !== "" ? $element : strtolower(trim((string) $xml->name));
                    $base = $client === "administrator" ? "administrator/templates/" : "templates/";
                    $line("LINK", $base . $name, $dir, $repoName, "template " . $name);
                    $mediaDest = $attr($xml->media ?? null, "destination");
                    $mediaFolder = $attr($xml->media ?? null, "folder");
                    if ($mediaDest !== "" && $mediaFolder !== "" && is_dir($dir . "/" . $mediaFolder)) {
                        $line("LINK", "media/" . $mediaDest, $dir . "/" . $mediaFolder, $repoName, "template " . $name . " media");
                    }
                }
            }
        }
        // Two manifests installing to the same place can not both be linked
        $seen = [];
        foreach ($out as $l) {
            $p = explode("|", $l);
            if ($p[0] === "LINK") {
                if (isset($seen[$p[1]]) && $seen[$p[1]] !== $p[2]) {
                    fwrite(STDOUT, "NOTE|" . $p[3] . "|" . $p[1] . " is claimed by both " . $seen[$p[1]] . " and " . $p[2] . ": only the first is linked\n");
                    continue;
                }
                if (isset($seen[$p[1]])) {
                    continue;
                }
                $seen[$p[1]] = $p[2];
            }
            fwrite(STDOUT, $l . "\n");
        }
    ' "$GIT_ROOT" "$ONLY"
}

# ---------------------------------------------------------------------------
# Acting on the plan
# ---------------------------------------------------------------------------
LINKED=0; CHANGED=0; SKIPPED=0; PROBLEMS=0

say() { echo -e "  $1"; }

# Runs a command as the owner of a repository, so files written there aren't root's
as_owner() {
    local repo=$1; shift
    if [ "$(id -u)" = 0 ]; then
        sudo -u "$(stat -c %U "$repo")" "$@"
    else
        "$@"
    fi
}

do_link() {   # do_link <path under HTML_ROOT> <source> <description>
    local rel=$1 source=$2 desc=$3 target="$HTML_ROOT/$1"
    if [ -L "$target" ]; then
        local current; current=$(readlink "$target")
        if [ "$current" = "$source" ]; then
            say "${GREEN}ok${NC}       $desc ${GREY}($rel)${NC}"
            LINKED=$((LINKED + 1))
            return
        fi
        say "${YELLOW}relink${NC}   $desc: $rel points to $current, will point to $source"
        if [ "$APPLY" = 1 ]; then
            rm "$target" && ln -s "$source" "$target"
        fi
        CHANGED=$((CHANGED + 1))
    elif [ -e "$target" ]; then
        say "${YELLOW}replace${NC}  $desc: installed copy at $rel is moved to the backup and linked to $source"
        if [ "$APPLY" = 1 ]; then
            mkdir -p "$BACKUP_ROOT/$(dirname "$rel")"
            mv "$target" "$BACKUP_ROOT/$rel"
            ln -s "$source" "$target"
        fi
        CHANGED=$((CHANGED + 1))
    elif [ "$ALL" = 1 ]; then
        say "${YELLOW}add${NC}      $desc: not installed here, will link $rel to $source"
        if [ "$APPLY" = 1 ]; then
            mkdir -p "$(dirname "$target")"
            ln -s "$source" "$target"
        fi
        CHANGED=$((CHANGED + 1))
    else
        say "${GREY}skip     $desc: not installed here ($rel); --all links it anyway${NC}"
        SKIPPED=$((SKIPPED + 1))
    fi
}

do_manifest() {   # do_manifest <repo> <manifest> <copy>
    local repo="$GIT_ROOT/$1" manifest=$2 copy=$3
    local rel="${copy#"$repo"/}" name; name=$(basename "$copy")
    if git -C "$repo" ls-files --error-unmatch "$rel" >/dev/null 2>&1; then
        if [ -L "$copy" ]; then
            say "${RED}tracked${NC}  manifest $rel is a symlink in git. Replace it with an ignored copy in a PR:"
        else
            say "${RED}tracked${NC}  manifest copy $rel is in git, so it would be released. In a PR:"
        fi
        say "         ${GREY}git rm --cached $rel; add /$rel to .gitignore; run this script again${NC}"
        PROBLEMS=$((PROBLEMS + 1))
        return
    fi
    local ignored=1
    git -C "$repo" check-ignore -q "$rel" 2>/dev/null || ignored=0
    if [ -f "$copy" ] && [ ! -L "$copy" ]; then
        if [ "$ignored" = 1 ]; then
            if cmp -s "$manifest" "$copy"; then
                say "${GREEN}ok${NC}       manifest copy $1/$rel"
            else
                say "${GREEN}ok${NC}       manifest copy $1/$rel ${GREY}(older than the manifest: fine for development)${NC}"
            fi
            return
        fi
        say "${YELLOW}ignore${NC}   manifest copy $1/$rel is not in .gitignore: will add /$rel"
    else
        [ -L "$copy" ] && say "${YELLOW}replace${NC}  manifest $1/$rel is an untracked symlink: will be replaced by a copy" \
                       || say "${YELLOW}copy${NC}     manifest $name into $1/$(dirname "$rel"), and add /$rel to .gitignore"
    fi
    if [ "$APPLY" = 1 ]; then
        [ -L "$copy" ] && as_owner "$repo" rm "$copy"
        [ -f "$copy" ] || as_owner "$repo" cp "$manifest" "$copy"
        if [ "$ignored" = 0 ]; then
            as_owner "$repo" bash -c 'printf "%s\n" "# Copy of the manifest for the local development site: never released" "/$1" >> "$2"' _ "$rel" "$repo/.gitignore"
        fi
    fi
    CHANGED=$((CHANGED + 1))
}

echo -e "${BLUE}=== Ramblers Tools: link $HTML_ROOT to $GIT_ROOT ===${NC}"
if [ "$APPLY" = 1 ]; then
    echo -e "Applying. Installed copies go to $BACKUP_ROOT"
else
    echo -e "${YELLOW}Dry run: nothing is changed. Run with sudo and --apply to do it.${NC}"
fi

PLAN=$(plan)
current_repo=""
while IFS='|' read -r kind a b c d; do
    [ -n "$kind" ] || continue
    repo=$([ "$kind" = "LINK" ] && echo "$c" || echo "$a")
    if [ "$repo" != "$current_repo" ]; then
        current_repo=$repo
        echo -e "\n${BLUE}$repo${NC} ${GREY}($(git -C "$GIT_ROOT/$repo" branch --show-current 2>/dev/null || echo '?'))${NC}"
    fi
    case "$kind" in
        LINK) do_link "$a" "$b" "$d" ;;
        MANIFEST) do_manifest "$a" "$b" "$c" ;;
        NOTE) say "${YELLOW}note${NC}     $b"; PROBLEMS=$((PROBLEMS + 1)) ;;
    esac
done <<< "$PLAN"

if [ "$APPLY" = 1 ] && [ "$CHANGED" -gt 0 ]; then
    # Joomla caches where namespaced classes live; it rebuilds the file on the next request
    rm -f "$HTML_ROOT/administrator/cache/autoload_psr4.php"
fi

echo -e "\n${BLUE}=== Summary ===${NC}"
echo "  already linked: $LINKED"
if [ "$APPLY" = 1 ]; then
    echo "  changed: $CHANGED"
else
    echo "  would change: $CHANGED"
fi
echo "  not installed, skipped: $SKIPPED"
echo "  to sort out by hand: $PROBLEMS"
[ "$APPLY" = 1 ] && [ -d "$BACKUP_ROOT" ] && echo "  installed copies moved to: $BACKUP_ROOT"
exit 0
