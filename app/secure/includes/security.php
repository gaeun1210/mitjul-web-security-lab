<?php
/* [보완 11] 로그인 무차별 대입(brute-force) 방어 + 보안 이벤트 로깅 — 보완 버전 전용
 *
 * 설계 포인트(면접 설명용):
 *  1) 실패 횟수를 '세션'이 아니라 '계정(DB)' 단위로 센다.
 *     hydra 같은 도구는 매 요청을 새 세션으로 보내서, 세션 기준 카운터는 영원히 0이다.
 *     계정(DB) 단위로 세면 접속 방식과 무관하게 그 계정의 실패가 누적된다.
 *  2) N회 연속 실패하면 일정 시간 '잠금'. 로그인에 성공하면 초기화한다(시간이 지난다고 저절로 풀리지 않음).
 *  3) 모든 로그인 시도 결과를 한 줄 로그로 남긴다.
 *     → 2단계에서 fail2ban이 이 로그를 보고 반복 공격 'IP'를 방화벽에서 자동 차단한다.
 *        (앱 잠금 = 계정 보호 / fail2ban = IP 차단, 두 겹으로 막는 구조)
 */

const LOGIN_MAX_FAILS = 5;                         // 이 횟수 연속 실패하면 계정 잠금
const LOGIN_LOCK_MIN  = 15;                        // 잠금 유지 시간(분)
// 로그 경로는 환경변수로 덮을 수 있게(운영 배치·테스트 편의). 없으면 기본 경로.
define('SECURITY_LOG', getenv('SECURITY_LOG') ?: '/var/log/mitjul/security.log');

/* 클라이언트 IP.
 * ※ 운영에서 리버스 프록시/로드밸런서 뒤라면 REMOTE_ADDR은 프록시 IP가 된다.
 *    그때는 '신뢰할 수 있는 프록시가 넣어준' X-Forwarded-For만 제한적으로 써야 한다(위조 가능하므로). */
function client_ip(): string {
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/* 보안 이벤트 한 줄 기록: "<ISO시각> <이벤트> ip=<IP> user=<아이디>"
 * fail2ban 필터가 이 형식에서 ip= 뒤의 주소를 정규식으로 잡아 차단한다. */
function security_log(string $event, string $user = '-'): void {
    $line = sprintf("%s %s ip=%s user=%s\n",
        date('c'), $event, client_ip(), preg_replace('/\s+/', '_', $user) ?: '-');
    @file_put_contents(SECURITY_LOG, $line, FILE_APPEND | LOCK_EX);
}

/* 계정이 지금 잠겨 있으면 true */
function is_locked(?array $user): bool {
    return $user && !empty($user['locked_until']) && strtotime($user['locked_until']) > time();
}
