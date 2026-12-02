<?php
require_once __DIR__ . "/../includes/db.php";
require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../includes/security.php";   // [보완 11] 잠금·로깅

// [보완 4] 로그인 CSRF 방지 — POST + 우리 로그인 화면에서 발급한 토큰이 있을 때만 처리
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: login.php");
    exit;
}
csrf_check();

$username = $_POST['username'] ?? '';
$password = $_POST['password'] ?? '';

// [보완 1] Prepared Statement — 아이디로만 조회
$stmt = $conn->prepare("SELECT * FROM users WHERE username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// [보완 11] (1) 계정이 잠겨 있으면 비밀번호가 맞아도 막는다
if (is_locked($user)) {
    security_log('LOGIN_BLOCKED', $username);
    header("Location: login.php?error=locked");
    exit;
}

// [보완 5] (2) 해시 검증 — 입력 원문이 저장된 해시에 맞는지 확인
if ($user && password_verify($password, $user['password'])) {
    // 성공 → 실패 카운터·잠금 초기화
    $reset = $conn->prepare("UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = ?");
    $reset->bind_param("i", $user['id']);
    $reset->execute();

    security_log('LOGIN_OK', $username);

    // [보완 7] 로그인 성공 직후 세션 ID 재발급 → 세션 고정 방지
    session_regenerate_id(true);
    $_SESSION['user_id']  = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['name']     = $user['name'];
    $_SESSION['role']     = $user['role'];
    header("Location: /index.php");
    exit;
}

// [보완 11] (3) 실패 처리
//  - 아이디가 틀렸든 비번이 틀렸든 '똑같은' 일반 오류를 돌려준다(아이디 존재 여부 노출 방지).
//  - 로그는 실패한 모든 시도에 남긴다 → 존재하지 않는 계정을 노리는 공격도 fail2ban이 IP로 잡는다.
security_log('LOGIN_FAILED', $username);

if ($user) {
    // 존재하는 계정만 실패 횟수를 누적하고, 임계치에 닿으면 잠근다.
    $fails = (int)$user['failed_attempts'] + 1;
    if ($fails >= LOGIN_MAX_FAILS) {
        // 잠금 시간은 코드 상수(사용자 입력 아님)라 SQL에 그대로 넣어도 안전
        $sql = "UPDATE users SET failed_attempts = ?, locked_until = NOW() + INTERVAL " . (int)LOGIN_LOCK_MIN . " MINUTE WHERE id = ?";
        $lock = $conn->prepare($sql);
        $lock->bind_param("ii", $fails, $user['id']);
        $lock->execute();
        security_log('ACCOUNT_LOCKED', $username);
    } else {
        $up = $conn->prepare("UPDATE users SET failed_attempts = ? WHERE id = ?");
        $up->bind_param("ii", $fails, $user['id']);
        $up->execute();
    }
}

header("Location: login.php?error=1");
exit;
