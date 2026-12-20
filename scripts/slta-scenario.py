"""Send a simulated mission to one explicitly selected SLTA practice run."""
import argparse
import getpass
import json
from urllib.error import HTTPError
from urllib.request import HTTPRedirectHandler, Request, build_opener


class RejectRedirect(HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("run", help="UUID run latihan dari panel operator")
parser.add_argument("--local", action="store_true", help="gunakan localhost:8010")
args = parser.parse_args()
origin = "http://127.0.0.1:8010" if args.local else "https://patriot.ghfr.my.id"
key = getpass.getpass("Bearer key tim latihan: ")
client = build_opener(RejectRedirect())


def send(path, **fields):
    body = json.dumps(dict(run=args.run, device="slta-simulator", **fields)).encode() if fields else None
    request = Request(f"{origin}/api/v1/device/{path}", data=body, headers={
        "Authorization": f"Bearer {key}", "Content-Type": "application/json",
        "Accept": "application/json", "User-Agent": "EduRover-SLTA-Simulator/1.0",
    })
    try:
        with client.open(request, timeout=15) as response:
            ack = json.load(response)
    except HTTPError as error:
        raise SystemExit(f"{path}: HTTP {error.code} {error.read(500).decode(errors='replace')}")
    print(path, ack.get("outcome"), ack.get("status", ""))
    if not ack.get("ok") or ack.get("outcome") != "accepted":
        raise SystemExit(ack.get("error") or "ACK gagal")
    return ack


current = send("current-run")
run = current.get("run") or {}
if (run.get("id"), run.get("category"), run.get("status")) != (args.run, "SLTA", "ready"):
    raise SystemExit("Pilih run latihan SLTA berstatus ready milik tim ini.")
send("start", started_ms=0)
send("telemetry", event="sample", metrics={"battery_v": 7.8}, occurred_ms=500)
for seq, (sensor, value) in enumerate([
    ("route", "checkpoint"), ("hazard", "detected"), ("base", "reached"),
], start=1):
    ack = send("events", sensor=sensor, value=value, device_seq=seq, seq=1, at_ms=seq * 1000)
    if ack.get("status") != "pending":
        raise SystemExit("Periksa mapping atribut SLTA di panel juri.")
send("laps", laps=[{"lap_no": 1, "lap_ms": 3500}])
send("finish", finished_ms=4000)
