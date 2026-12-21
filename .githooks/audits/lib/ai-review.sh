#!/bin/bash
# ==============================================================================
# Penilai AI untuk audit git hook (dipakai bersama oleh audits/02 dan audits/03).
# ==============================================================================
# Urutan penilai: AUDIT_AI_ENGINES (dipisah koma). Yang pertama = penilai utama, sisanya cadangan
# yang dicoba berurutan bila penilai sebelumnya gagal (kuota habis/timeout/error) atau tidak memberi
# putusan PASSED/REJECTED. Engine yang belum terpasang dilewati.
#
# Pengaturan dibaca dari environment, lalu dari .env.local / .env di root repo (hanya kunci di bawah ini):
#   AUDIT_AI_ENGINES        default: agy,opencode,claude
#   AGY_MODEL               default: Gemini 4 Hydrogen (Medium)      AGY_TIMEOUT             default: 180 (detik)
#   OPENCODE_MODEL          default: opencode/deepseek-v4.1-flash-free
#   OPENCODE_FALLBACK_MODEL (opsional) model kedua opencode bila model utama error server
#   OPENCODE_TIMEOUT        default: 300 (alias lama: AUDIT_FALLBACK_TIMEOUT)
#   CLAUDE_AUDIT_MODEL      default: sonnet            CLAUDE_AUDIT_TIMEOUT    default: 300
# ==============================================================================

export PATH="$HOME/.local/bin:$HOME/.opencode/bin:/usr/local/bin:$PATH"

_audit_load_env() {
    local root key file line val
    root="$(git rev-parse --show-toplevel 2>/dev/null || pwd)"
    for key in AUDIT_AI_ENGINES AGY_MODEL AGY_TIMEOUT OPENCODE_MODEL OPENCODE_FALLBACK_MODEL \
        OPENCODE_TIMEOUT AUDIT_FALLBACK_TIMEOUT CLAUDE_AUDIT_MODEL CLAUDE_AUDIT_TIMEOUT; do
        [ -n "${!key:-}" ] && continue
        for file in "$root/.env.local" "$root/.env"; do
            [ -f "$file" ] || continue
            line=$(grep -E "^[[:space:]]*${key}=" "$file" | tail -1)
            [ -z "$line" ] && continue
            val="${line#*=}"
            val="${val%%[[:space:]]#*}"
            val="$(echo "$val" | sed -e 's/^[[:space:]]*//' -e 's/[[:space:]]*$//' -e 's/^"\(.*\)"$/\1/' -e "s/^'\(.*\)'$/\1/")"
            [ -n "$val" ] && export "$key=$val" && break
        done
    done
}

_audit_has_verdict() { echo "$1" | grep -qE "PASSED|REJECTED"; }

# Menjalankan satu engine. Mengisi RESULT dan mengembalikan exit code; 127 = engine belum terpasang.
_audit_run_engine() {
    local engine="$1" prompt_file="$2" opencode_bin
    case "$engine" in
        agy)
            command -v agy &> /dev/null || return 127
            RESULT=$(timeout "${AGY_TIMEOUT:-180}s" agy --model "${AGY_MODEL:-Gemini 4 Hydrogen (Medium)}" --disable-slash-commands --print "$(cat "$prompt_file")" < /dev/null 2>&1)
            ;;
        opencode)
            opencode_bin=$(command -v opencode || echo "$HOME/.opencode/bin/opencode")
            [ -x "$opencode_bin" ] || return 127
            local to="${OPENCODE_TIMEOUT:-${AUDIT_FALLBACK_TIMEOUT:-300}}"
            RESULT=$(timeout "${to}s" "$opencode_bin" run -m "${OPENCODE_MODEL:-opencode/deepseek-v4.1-flash-free}" "$(cat "$prompt_file")" 2>&1)
            local rc=$?
            if { [ $rc -ne 0 ] || echo "$RESULT" | grep -qi "Unexpected server error"; } && [ -n "${OPENCODE_FALLBACK_MODEL:-}" ]; then
                echo "⚠️ [Audit] Model ${OPENCODE_MODEL:-opencode/deepseek-v4.1-flash-free} error, mencoba ${OPENCODE_FALLBACK_MODEL}..."
                RESULT=$(timeout "${to}s" "$opencode_bin" run -m "$OPENCODE_FALLBACK_MODEL" "$(cat "$prompt_file")" 2>&1)
                rc=$?
            fi
            return $rc
            ;;
        claude)
            command -v claude &> /dev/null || return 127
            # Tanpa tool, MCP, dan pengaturan proyek: Claude hanya menilai teks prompt.
            RESULT=$(timeout "${CLAUDE_AUDIT_TIMEOUT:-300}s" claude -p --model "${CLAUDE_AUDIT_MODEL:-sonnet}" --tools "" \
                --strict-mcp-config --setting-sources "" --disable-slash-commands --no-session-persistence < "$prompt_file" 2>&1)
            ;;
        *)
            echo "⚠️ [Audit] Engine tidak dikenal di AUDIT_AI_ENGINES: '$engine' (pilihan: agy, opencode, claude)."
            return 127
            ;;
    esac
}

# run_ai_review <prompt_file> <label>
# Mengisi: RESULT (keluaran penilai), AI_EXIT_CODE (0 = ada penilai yang menjawab), REVIEWER (nama penilai).
run_ai_review() {
    local prompt_file="$1" label="$2" engine rc primary="" tried=0 engines
    _audit_load_env
    IFS=', ' read -ra engines <<< "${AUDIT_AI_ENGINES:-agy,opencode,claude}"

    RESULT=""
    AI_EXIT_CODE=1
    REVIEWER="-"
    for engine in "${engines[@]}"; do
        [ -z "$engine" ] && continue
        [ -z "$primary" ] && primary="$engine"
        _audit_run_engine "$engine" "$prompt_file"
        rc=$?
        if [ $rc -eq 127 ]; then
            echo "⚠️ [$label] Penilai '$engine' tidak tersedia, dilewati."
            continue
        fi
        tried=$((tried + 1))
        AI_EXIT_CODE=$rc
        if [ "$engine" = "$primary" ]; then REVIEWER="penilai utama ($engine)"; else REVIEWER="penilai cadangan ($engine)"; fi
        if [ $rc -eq 0 ] && _audit_has_verdict "$RESULT"; then
            return 0
        fi
        echo "⚠️ [$label] Penilai '$engine' gagal atau tidak memberi putusan (exit $rc), mencoba penilai berikutnya..."
    done

    if [ $tried -eq 0 ]; then
        RESULT="Tidak ada penilai AI yang tersedia (AUDIT_AI_ENGINES=${AUDIT_AI_ENGINES:-agy,opencode,claude})."
        AI_EXIT_CODE=1
    fi
    return 0
}
