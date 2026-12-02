#!/bin/sh
# 공격자 역할 스크립트 (시연용) — 실행: docker compose run --rm attacker
#
# 계정 잠금(1단계)을 피하려고 매번 '다른 아이디'로 로그인을 시도합니다.
# 존재하지 않는 아이디라 계정 잠금은 걸리지 않지만, 실패는 전부 보안 로그에 남고
# fail2ban 이 같은 IP(172.30.0.66)에서 반복된 실패를 보고 방화벽에서 차단합니다.
#
# ※ 보완 서버는 로그인 요청에 CSRF 토큰을 요구하므로, 매번 로그인 화면을 먼저 받아 토큰을 꺼내 씁니다.

TARGET="http://secure"
TRIES=20
i=1

echo "== 공격 시작: $TARGET 에 아이디를 바꿔가며 로그인 시도 (${TRIES}회) =="
while [ "$i" -le "$TRIES" ]; do
  user="guess$i"
  rm -f /tmp/jar

  page=$(curl -s -m 3 -c /tmp/jar "$TARGET/account/login.php")
  if [ $? -ne 0 ]; then
    echo "[$i] user=$user  -> 접속 실패 (서버가 연결을 거부함 = IP 차단됨)"
    i=$((i + 1)); sleep 1; continue
  fi

  token=$(printf '%s' "$page" | sed -n 's/.*name="csrf_token" value="\([^"]*\)".*/\1/p' | head -n 1)

  result=$(curl -s -m 3 -b /tmp/jar -o /dev/null -w '%{http_code} %{redirect_url}' \
    --data-urlencode "username=$user" \
    --data-urlencode "password=wrong$i" \
    --data-urlencode "csrf_token=$token" \
    "$TARGET/account/login_process.php")
  if [ $? -ne 0 ]; then
    echo "[$i] user=$user  -> 접속 실패 (서버가 연결을 거부함 = IP 차단됨)"
  else
    echo "[$i] user=$user  -> 응답 $result"
  fi

  i=$((i + 1)); sleep 1
done
echo "== 공격 종료 =="
