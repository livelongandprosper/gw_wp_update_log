#!/usr/bin/env bash
# ==============================================================================
# GW WP Update Log - Production Build & Packaging Script
# ==============================================================================
# Generates a clean, production-ready WordPress plugin ZIP archive ready
# for direct upload via WordPress Admin (Plugins > Add New > Upload Plugin).
#
# Usage:
#   ./build.sh [OPTIONS]
#
# Options:
#   -c, --clean         Clean temporary build/ directory before building (preserves dist/)
#   -s, --skip-tests    Skip automated test suite execution (if present)
#   -n, --no-less       Skip LESS stylesheet recompilation
#   -h, --help          Show this help message
# ==============================================================================

set -euo pipefail

# Text formatting
BOLD="\033[1m"
GREEN="\033[0;32m"
BLUE="\033[0;34m"
YELLOW="\033[0;33m"
RED="\033[0;31m"
RESET="\033[0m"

# Project root resolution
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="${SCRIPT_DIR}"

# Locate plugin source directory
PLUGIN_SLUG="gw_wp_update_log"
GITHUB_REPO="livelongandprosper/gw_wp_update_log"
if [[ -f "${ROOT_DIR}/gw_wp_update_log.php" ]]; then
  PLUGIN_DIR="${ROOT_DIR}"
elif [[ -d "${ROOT_DIR}/gw_wp_update_log" && -f "${ROOT_DIR}/gw_wp_update_log/gw_wp_update_log.php" ]]; then
  PLUGIN_DIR="${ROOT_DIR}/gw_wp_update_log"
else
  echo -e "${RED}Error: Main plugin directory or gw_wp_update_log.php not found.${RESET}"
  exit 1
fi

PLUGIN_FILE="${PLUGIN_DIR}/gw_wp_update_log.php"
DIST_DIR="${ROOT_DIR}/dist"
BUILD_DIR="${ROOT_DIR}/build"

# Default flags
CLEAN_FIRST=false
SKIP_TESTS=false
SKIP_LESS=false

# Parse arguments
while [[ $# -gt 0 ]]; do
  case "$1" in
    -c|--clean)
      CLEAN_FIRST=true
      shift
      ;;
    -s|--skip-tests)
      SKIP_TESTS=true
      shift
      ;;
    -n|--no-less|--no-sass|--no-css)
      SKIP_LESS=true
      shift
      ;;
    -h|--help)
      echo -e "${BOLD}GW WP Update Log - Build & Packaging Script${RESET}"
      echo ""
      echo "Generates an installable WordPress plugin ZIP archive in the 'dist/' directory."
      echo ""
      echo -e "${BOLD}Usage:${RESET} ./build.sh [options]"
      echo ""
      echo -e "${BOLD}Options:${RESET}"
      echo "  -c, --clean        Remove old build/ staging artifacts before packaging (preserves versioned ZIPs in dist/)"
      echo "  -s, --skip-tests   Skip test suite verification"
      echo "  -n, --no-less      Skip LESS stylesheet recompilation"
      echo "  -h, --help         Show this help information"
      exit 0
      ;;
    *)
      echo -e "${RED}Unknown option: $1${RESET}"
      echo "Use ./build.sh --help for available options."
      exit 1
      ;;
  esac
done

echo -e "${BLUE}${BOLD}======================================================${RESET}"
echo -e "${BLUE}${BOLD}  GW WP Update Log - Plugin Packaging Pipeline        ${RESET}"
echo -e "${BLUE}${BOLD}======================================================${RESET}"

# 1. Validate Plugin Header & Version Extraction
if [[ ! -f "${PLUGIN_FILE}" ]]; then
  echo -e "${RED}Error: Main plugin file not found at ${PLUGIN_FILE}${RESET}"
  exit 1
fi

VERSION=$(grep -E '^[ \t\/*#]*Version:' "${PLUGIN_FILE}" | head -n1 | sed -E 's/.*Version:[ \t]*([0-9]+(\.[0-9]+)*).*/\1/' | tr -d '\r\n')

if [[ -z "${VERSION}" ]]; then
  echo -e "${YELLOW}Warning: Could not automatically detect version from plugin header. Defaulting to 'latest'.${RESET}"
  VERSION="latest"
else
  echo -e "📦 Plugin Slug:    ${BOLD}${PLUGIN_SLUG}${RESET}"
  echo -e "🏷️  Plugin Version: ${BOLD}v${VERSION}${RESET}"
  echo -e "🔗 GitHub Repo:    ${BOLD}${GITHUB_REPO}${RESET}"
fi

# Verify GITHUB_REPO constant in plugin file matches build configuration
PLUGIN_GITHUB_REPO=$(grep -E "const GITHUB_REPO[[:space:]]*=" "${PLUGIN_FILE}" | head -n1 | sed -E "s/.*['\"]([^'\"]+)['\"].*/\1/" | tr -d '\r\n')
if [[ -n "${PLUGIN_GITHUB_REPO}" && "${PLUGIN_GITHUB_REPO}" != "${GITHUB_REPO}" ]]; then
  echo -e "${RED}Error: GITHUB_REPO in ${PLUGIN_FILE} ('${PLUGIN_GITHUB_REPO}') does not match '${GITHUB_REPO}'.${RESET}"
  exit 1
fi

# 2. Clean temporary build directory if requested (preserve existing versioned archives in dist/)
if [[ "${CLEAN_FIRST}" == true ]]; then
  echo -e "\n🧹 Cleaning temporary build directory..."
  rm -rf "${BUILD_DIR}"
  echo -e "   ${GREEN}Cleaned build/ directory (existing versioned archives in dist/ preserved).${RESET}"
fi

# 3. LESS Compilation
if [[ "${SKIP_LESS}" == false ]]; then
  echo -e "\n🎨 Checking & compiling LESS stylesheets..."
  LESS_BIN=""
  if command -v lessc >/dev/null 2>&1; then
    LESS_BIN="lessc"
  elif command -v npx >/dev/null 2>&1 && npx lessc --version >/dev/null 2>&1; then
    LESS_BIN="npx lessc"
  fi

  if [[ -f "${PLUGIN_DIR}/src/css/backend_style.less" ]]; then
    if [[ -n "${LESS_BIN}" ]]; then
      ${LESS_BIN} "${PLUGIN_DIR}/src/css/backend_style.less" "${PLUGIN_DIR}/src/css/backend_style.css"
      echo -e "   ${GREEN}✓ Compiled: backend_style.less -> backend_style.css${RESET}"
    else
      echo -e "   ${YELLOW}⚠ LESS compiler not found in PATH. Using existing compiled CSS file.${RESET}"
      if [[ ! -f "${PLUGIN_DIR}/src/css/backend_style.css" ]]; then
        echo -e "${RED}Error: Compiled CSS file is missing and LESS compiler is not installed.${RESET}"
        exit 1
      fi
    fi
  else
    echo -e "   ${YELLOW}ℹ No LESS files found to compile.${RESET}"
  fi
else
  echo -e "\n⏭️  Skipping LESS compilation (--no-less flag supplied)."
fi

# 4. Automated Test Suite Verification (if present)
if [[ "${SKIP_TESTS}" == false ]]; then
  echo -e "\n🧪 Checking for automated test suite..."
  PHPUNIT_BIN=""
  if [[ -f "${ROOT_DIR}/vendor/bin/phpunit" ]]; then
    PHPUNIT_BIN="${ROOT_DIR}/vendor/bin/phpunit"
  elif [[ -f "${PLUGIN_DIR}/vendor/bin/phpunit" ]]; then
    PHPUNIT_BIN="${PLUGIN_DIR}/vendor/bin/phpunit"
  elif command -v phpunit >/dev/null 2>&1; then
    PHPUNIT_BIN="phpunit"
  fi

  if [[ -n "${PHPUNIT_BIN}" && (-f "${ROOT_DIR}/phpunit.xml" || -f "${ROOT_DIR}/phpunit.xml.dist" || -f "${PLUGIN_DIR}/phpunit.xml" || -f "${PLUGIN_DIR}/phpunit.xml.dist") ]]; then
    CONFIG_FILE=""
    if [[ -f "${ROOT_DIR}/phpunit.xml" ]]; then
      CONFIG_FILE="${ROOT_DIR}/phpunit.xml"
    elif [[ -f "${ROOT_DIR}/phpunit.xml.dist" ]]; then
      CONFIG_FILE="${ROOT_DIR}/phpunit.xml.dist"
    elif [[ -f "${PLUGIN_DIR}/phpunit.xml" ]]; then
      CONFIG_FILE="${PLUGIN_DIR}/phpunit.xml"
    elif [[ -f "${PLUGIN_DIR}/phpunit.xml.dist" ]]; then
      CONFIG_FILE="${PLUGIN_DIR}/phpunit.xml.dist"
    fi

    if "${PHPUNIT_BIN}" -c "${CONFIG_FILE}"; then
      echo -e "   ${GREEN}✓ PHPUnit test suite passed successfully.${RESET}"
    else
      echo -e "${RED}Error: PHPUnit test suite failed. Aborting build.${RESET}"
      exit 1
    fi
  elif [[ -f "${ROOT_DIR}/tests/run.php" ]]; then
    if command -v php >/dev/null 2>&1; then
      if php "${ROOT_DIR}/tests/run.php" "${PLUGIN_FILE}"; then
        echo -e "   ${GREEN}✓ tests/run.php passed successfully.${RESET}"
      else
        echo -e "${RED}Error: tests/run.php failed. Aborting build.${RESET}"
        exit 1
      fi
    else
      echo -e "   ${YELLOW}⚠ tests/run.php found but php is not in PATH, skipping.${RESET}"
    fi
  elif [[ -d "${ROOT_DIR}/tests" || -d "${PLUGIN_DIR}/tests" ]]; then
    echo -e "   ${YELLOW}⚠ Tests directory found but no test runner configured, skipping.${RESET}"
  else
    echo -e "   ${YELLOW}ℹ No test suite configured, skipping.${RESET}"
  fi
else
  echo -e "\n⏭️  Skipping automated tests (--skip-tests flag supplied)."
fi

# 5. Prepare Staging Directory Structure
echo -e "\n📁 Preparing clean distribution staging..."
STAGE_DIR="${BUILD_DIR}/${PLUGIN_SLUG}"
rm -rf "${STAGE_DIR}"
mkdir -p "${STAGE_DIR}"
mkdir -p "${DIST_DIR}"

# Copy Core Runtime Files
cp "${PLUGIN_FILE}" "${STAGE_DIR}/"
if [[ -f "${PLUGIN_DIR}/index.php" ]]; then
  cp "${PLUGIN_DIR}/index.php" "${STAGE_DIR}/"
fi
if [[ -f "${PLUGIN_DIR}/README.md" ]]; then
  cp "${PLUGIN_DIR}/README.md" "${STAGE_DIR}/"
elif [[ -f "${ROOT_DIR}/README.md" ]]; then
  cp "${ROOT_DIR}/README.md" "${STAGE_DIR}/"
fi
if [[ -f "${PLUGIN_DIR}/CHANGELOG.md" ]]; then
  cp "${PLUGIN_DIR}/CHANGELOG.md" "${STAGE_DIR}/"
elif [[ -f "${ROOT_DIR}/CHANGELOG.md" ]]; then
  cp "${ROOT_DIR}/CHANGELOG.md" "${STAGE_DIR}/"
fi
if [[ -f "${PLUGIN_DIR}/LICENSE.txt" ]]; then
  cp "${PLUGIN_DIR}/LICENSE.txt" "${STAGE_DIR}/"
elif [[ -f "${ROOT_DIR}/LICENSE.txt" ]]; then
  cp "${ROOT_DIR}/LICENSE.txt" "${STAGE_DIR}/"
fi
if [[ -f "${PLUGIN_DIR}/uninstall.php" ]]; then
  cp "${PLUGIN_DIR}/uninstall.php" "${STAGE_DIR}/"
fi

# Copy Directories
if [[ -d "${PLUGIN_DIR}/src" ]]; then
  cp -R "${PLUGIN_DIR}/src" "${STAGE_DIR}/"
fi
if [[ -d "${PLUGIN_DIR}/languages" ]]; then
  cp -R "${PLUGIN_DIR}/languages" "${STAGE_DIR}/"
fi
if [[ -d "${PLUGIN_DIR}/includes" ]]; then
  cp -R "${PLUGIN_DIR}/includes" "${STAGE_DIR}/"
fi
if [[ -d "${PLUGIN_DIR}/templates" ]]; then
  cp -R "${PLUGIN_DIR}/templates" "${STAGE_DIR}/"
fi
if [[ -d "${PLUGIN_DIR}/assets" ]]; then
  cp -R "${PLUGIN_DIR}/assets" "${STAGE_DIR}/"
fi

# Remove development / unneeded files from staging
find "${STAGE_DIR}" -type f -name ".DS_Store" -delete
find "${STAGE_DIR}" -type f -name "Thumbs.db" -delete
find "${STAGE_DIR}" -type f -name "*.map" -delete
find "${STAGE_DIR}" -type f -name "*.log" -delete
find "${STAGE_DIR}" -type f -name ".gitkeep" -delete
find "${STAGE_DIR}" -type d -name ".git" -exec rm -rf {} + 2>/dev/null || true

# 6. Create ZIP Archives
echo -e "\n🗜️  Creating WordPress plugin ZIP package..."

VERSIONED_ZIP="${DIST_DIR}/${PLUGIN_SLUG}-v${VERSION}.zip"
LATEST_ZIP="${DIST_DIR}/${PLUGIN_SLUG}.zip"

# Remove existing archives if present
rm -f "${VERSIONED_ZIP}" "${LATEST_ZIP}"

# Navigate to build folder and create ZIP containing plugin directory
(
  cd "${BUILD_DIR}"
  if command -v zip >/dev/null 2>&1; then
    zip -r -q -9 "${VERSIONED_ZIP}" "${PLUGIN_SLUG}"
  else
    echo -e "${RED}Error: 'zip' utility not found. Please install zip CLI.${RESET}"
    exit 1
  fi
)

# Also create the generic slug ZIP for easy direct deployment
cp "${VERSIONED_ZIP}" "${LATEST_ZIP}"

# Calculate file size & checksum
ZIP_SIZE=$(du -h "${VERSIONED_ZIP}" | cut -f1 | tr -d ' ')

if command -v shasum >/dev/null 2>&1; then
  CHECKSUM=$(shasum -a 256 "${VERSIONED_ZIP}" | cut -d' ' -f1)
elif command -v sha256sum >/dev/null 2>&1; then
  CHECKSUM=$(sha256sum "${VERSIONED_ZIP}" | cut -d' ' -f1)
else
  CHECKSUM="N/A"
fi

# Clean temporary build staging
rm -rf "${BUILD_DIR}"

# 7. Summary & Result
echo -e "\n${GREEN}${BOLD}======================================================${RESET}"
echo -e "${GREEN}${BOLD}  ✨ Build & Packaging Completed Successfully!       ${RESET}"
echo -e "${GREEN}${BOLD}======================================================${RESET}"
echo -e "📦 Package (Versioned): ${BOLD}${VERSIONED_ZIP}${RESET}"
echo -e "📦 Package (Upload):    ${BOLD}${LATEST_ZIP}${RESET}"
echo -e "📊 Archive Size:        ${BOLD}${ZIP_SIZE}${RESET}"
if [[ "${CHECKSUM}" != "N/A" ]]; then
  echo -e "🔒 SHA256 Checksum:     ${CHECKSUM}"
fi
echo -e "\n${BOLD}WordPress Upload Instructions:${RESET}"
echo "1. Go to WordPress Admin: Plugins > Add New (Installieren) > Upload Plugin (Plugin hochladen)"
echo "2. Select '${LATEST_ZIP}' (or '${VERSIONED_ZIP}')"
echo "3. Click 'Install Now' and activate the plugin."
echo -e "\n${BOLD}GitHub Release Instructions (${GITHUB_REPO}):${RESET}"
echo "1. Commit & tag:  git tag -a v${VERSION} -m \"Release v${VERSION}\" && git push origin main --tags"
echo "2. Create release: https://github.com/${GITHUB_REPO}/releases/new?tag=v${VERSION}"
echo "   (or via CLI:    gh release create v${VERSION} \"${LATEST_ZIP}\" --repo ${GITHUB_REPO} --title \"v${VERSION}\")"
echo "3. Upload '${LATEST_ZIP}' as release asset (required for automatic WordPress updates)."
echo ""
