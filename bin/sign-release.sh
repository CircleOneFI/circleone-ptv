#!/usr/bin/env bash
# Signs the draft release the release workflow made for a tag, and publishes it.
#
#   bin/sign-release.sh v0.5.0
#
# Sites install an update only when its zip carries a signature of a key in
# Ptv_Updater::RELEASE_KEYS for that release, so this runs on the
# maintainer's computer with the key git signs commits with. It builds the
# zip here from the tag, exactly as the workflow does (npm ci, npm run build,
# npm run plugin-zip, in a temporary folder), signs that zip, never bytes
# from GitHub, and replaces the draft's zip with it. The draft's zip must
# hold the same files byte for byte outside build/; the compiled block in
# build/ differs between the workflow's Linux and this computer, so its
# differences are only shown.
set -euo pipefail
cd "$(dirname "$0")/.."

tag="${1:?usage: bin/sign-release.sh vX.Y.Z}"
repo="CircleOneFI/circleone-ptv"
slug="circleone-ptv"
namespace="circleone-ptv-release"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

if [ "$(gh release view "$tag" --repo "$repo" --json isDraft --jq .isDraft)" != "true" ]; then
	echo "$tag is not a draft release. A published release cannot be changed: release a new version." >&2
	exit 1
fi

commit="$(git rev-parse "$tag^{commit}")"
remote="$(git ls-remote origin "refs/tags/$tag^{}" "refs/tags/$tag" | tail -1 | cut -f1)"
if [ "$commit" != "$remote" ] || ! git merge-base --is-ancestor "$commit" main; then
	echo "$tag here ($commit) is not the pushed $tag ($remote) on main." >&2
	exit 1
fi

# Dependency code runs in this build: give it no signing agent, no tokens and
# not the real home directory (npm keeps its cache), and run no install scripts.
mkdir "$work/home"
build_env=( env -i "PATH=$PATH" "HOME=$work/home" "npm_config_cache=$HOME/.npm" "LANG=${LANG:-C}" )
# The tag's files only: the repository's own node_modules and build/ are not used.
mkdir "$work/src"
git archive "$tag" | tar -x -C "$work/src"
(
	cd "$work/src"
	"${build_env[@]}" npm ci --ignore-scripts --no-audit --no-fund
	"${build_env[@]}" npm run build
	"${build_env[@]}" npm run plugin-zip
)
cp "$work/src/$slug.zip" "$work/local.zip"

gh release download "$tag" --repo "$repo" --pattern "$slug.zip" --dir "$work/release"
mkdir "$work/released" "$work/local" "$work/released-build" "$work/local-build"
unzip -q "$work/release/$slug.zip" -d "$work/released"
unzip -q "$work/local.zip" -d "$work/local"
for side in released local; do
	if [ -d "$work/$side/$slug/build" ]; then
		mv "$work/$side/$slug/build" "$work/$side-build/build"
	fi
done
if ! diff -r "$work/released" "$work/local" >/dev/null; then
	echo "Outside build/, the zip of the draft release differs from $tag built here. Not signed:" >&2
	diff -rq "$work/released" "$work/local" | sed "s#$work/released/#workflow: #g; s#$work/local/#here: #g" >&2 || true
	exit 1
fi
if ! diff -r "$work/released-build" "$work/local-build" >/dev/null; then
	echo "build/ differs from the workflow's (expected: it was compiled on another system). The zip built here is the one signed:"
	diff -rq "$work/released-build" "$work/local-build" | sed "s#$work/released-build/#workflow: #g; s#$work/local-build/#here: #g" || true
fi

key="$(git config --get user.signingkey)"
case "$key" in
	ssh-*) printf '%s\n' "$key" > "$work/key.pub" ;;
	*) cp "${key/#\~/$HOME}" "$work/key.pub" ;;
esac
signer="$(git config --get gpg.ssh.program || echo ssh-keygen)"
# No extension: ssh-keygen appends .sig, some signers replace the extension.
cp "$work/local.zip" "$work/payload"
"$signer" -Y sign -n "$namespace-$tag" -f "$work/key.pub" "$work/payload"
mkdir "$work/upload"
cp "$work/local.zip" "$work/upload/$slug.zip"
mv "$work/payload.sig" "$work/upload/$slug.zip.sig"

# Check the signature as the plugin does, with the keys the tag trusts.
git show "$tag:includes/class-ptv-updater.php" > "$work/updater.php"
if ! php -r 'define( "ABSPATH", "/" ); require $argv[1]; exit( Ptv_Updater::verify_signature( $argv[2], (string) file_get_contents( $argv[3] ), Ptv_Updater::RELEASE_KEYS, $argv[4] ) ? 0 : 1 );' "$work/updater.php" "$work/upload/$slug.zip" "$work/upload/$slug.zip.sig" "$tag"; then
	echo "The plugin would refuse this signature: is your key in Ptv_Updater::RELEASE_KEYS?" >&2
	exit 1
fi

# The SBOMs the workflow attached stay as they are.
gh release upload "$tag" "$work/upload/$slug.zip" "$work/upload/$slug.zip.sig" --repo "$repo" --clobber
gh release edit "$tag" --repo "$repo" --draft=false --latest
echo "Published $tag with its signature."
