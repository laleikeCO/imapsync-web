#!/bin/sh
# Ersatz für imapsync in den Tests – spricht mit keinem Mailserver.
# Das Verhalten hängt vom Benutzernamen (--user1) ab:
#   authfail…  Login-Fehler am Quellserver (Exit 161)
#   flaky…     erster Lauf scheitert mit Verbindungsfehler (Exit 101), der zweite gelingt
#   slow…      meldet Fortschritt und läuft dann 60 Sekunden
#   sonst      erfolgreicher Lauf mit 40 Mails

user=""; tmp="/tmp"; pf=""; dry=0
while [ $# -gt 0 ]; do
  case "$1" in
    --user1)     user="$2"; shift ;;
    --tmpdir)    tmp="$2"; shift ;;
    --passfile1) pf="$2"; shift ;;
    --dry)       dry=1 ;;
  esac
  shift
done

echo "Fake imapsync für $user"
if [ ! -r "$pf" ]; then
  echo "Failure: file from parameter --passfile1 does not exist or is not readable"
  exit 64
fi

case "$user" in
  authfail*)
    echo "Err 1/1: Host1 failure: Error login on [host1] with user [$user] auth [LOGIN]: 2 NO Authentication failed"
    echo "Exiting with return value 161 (EXIT_AUTHENTICATION_FAILURE_USER1)"
    exit 161 ;;
  flaky*)
    marker="$tmp/flaky-$user"
    if [ ! -e "$marker" ]; then
      : > "$marker"
      echo "Err 1/1: Host1 failure: can not open imap connection on host1"
      echo "Exiting with return value 101 (EXIT_CONNECTION_FAILURE_HOST1)"
      exit 101
    fi ;;
  slow*)
    echo "msg INBOX/1 {100}  copied to INBOX/1  0.50 msgs/s  10.000 KiB/s 1.500 MiB copied ETA: Monday 1 January 2026  40 s  30/40 msgs left"
    exec sleep 60 ;;
esac

echo "Host1 Nb messages:                   40 messages"
echo "Host1 Total size:               1048576 bytes (1.000 MiB)"
if [ "$dry" = 1 ]; then
  echo "Messages transferred                    : 0 	(could be 40 without --dry mode)"
  echo "Total bytes transferred                 : 0 (0.000 KiB)"
else
  echo "Messages transferred                    : 40 "
  echo "Total bytes transferred                 : 1048576 (1.000 MiB)"
fi
echo "Detected 0 errors"
echo "Exiting with return value 0 (EX_OK: successful termination)"
exit 0
