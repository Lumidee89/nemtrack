# Connecting a Teltonika FMB920 tracker

The FMB920 sends GPS data over the mobile network to a TCP port on the NEMTRACK server. A listener process decodes the data and stores it as vehicle telemetry. The mobile app and web portal then show it.

```
FMB920 ──2G/GPRS──▶ server:5027 (tracking:teltonika-listen) ──▶ database ──▶ API ──▶ mobile app / portal
```

## 1. Register the tracker in NEMTRACK

In the web portal, open **Vehicle tracking** and choose **Add vehicle**. Enter the tracker's **IMEI**: the 15-digit number printed on the device label, also shown in Teltonika Configurator.

The listener refuses trackers whose IMEI is not registered.

## 2. Run the listener on the server

```bash
php artisan migrate
php artisan tracking:teltonika-listen          # add -v to log every packet
```

The listener uses port 5027 by default; set `TELTONIKA_PORT` in `.env` to change it. Open that port for **inbound TCP** in the server firewall and any cloud security group.

Keep the listener running under Supervisor or systemd, for example with this Supervisor program:

```ini
[program:nemtrack-teltonika]
command=php /var/www/nemtrack/artisan tracking:teltonika-listen
autostart=true
autorestart=true
stopsignal=TERM
user=www-data
stdout_logfile=/var/log/nemtrack-teltonika.log
```

Restart it after each deploy so it runs the new code: `supervisorctl restart nemtrack-teltonika`.

## 3. Configure the device

Connect the FMB920 to Teltonika Configurator over USB or Bluetooth, then set the following.

- **SIM card:** a Micro-SIM with a data plan, PIN disabled. The FMB920 is **2G only (GSM/GPRS)**, so the network must still offer 2G in your area.
- **GPRS:** the APN, user and password of the SIM's network operator.
- **Server settings:**
  - Domain: your server's public IP address or domain name.
  - Port: `5027`, or your `TELTONIKA_PORT` value.
  - Protocol: **TCP**.
- **Data protocol:** Codec 8 (the default) or Codec 8 Extended. Both are supported.
- **Data acquisition**, a suggested starting point:
  - Moving: every 10–30 s, or every 100–300 m, or a 15–30° heading change.
  - Stopped: every 300 s.

  The device's factory default when stopped is 3600 s. With that default, a parked vehicle shows as offline after 15 minutes (`TRACKING_OFFLINE_AFTER_MINUTES`).
- **I/O elements:** keep Ignition (239), Movement (240), External voltage (66), Battery voltage (67), GSM signal (21) and Total odometer (16) enabled.
- **Scenarios** that raise alerts in NEMTRACK. Set each one's priority to *High* or *Panic* so it is sent immediately:

  | Scenario | Alert in NEMTRACK |
  | --- | --- |
  | Crash detection (247) | Critical |
  | Towing detection (246) | Critical |
  | Unplug detection (252) | Critical |
  | Jamming detection (249) | Critical |
  | GNSS jamming (318) | Critical |
  | Over speeding (255) | Warning |

  Set the speed limit in the over-speeding scenario. Critical alerts appear in the mobile app as an emergency pop-up for organization admins, security officers and super admins.

Once the device has GPS and network, its status LEDs settle. The listener logs `<IMEI> connected` and the vehicle shows as online.

## Testing without the device

The simulator behaves like an FMB920. It logs in with an IMEI and sends a short drive:

```bash
php artisan tracking:teltonika-listen &
php artisan tracking:teltonika-simulate 356307042441013 --packets=10 --event=crash
```

The `--event` option accepts `crash`, `towing`, `unplug`, `jamming` or `overspeed`.

A physical device cannot reach `localhost`. To test real hardware against a development machine, expose port 5027 with a TCP tunnel, such as `ngrok tcp 5027`, and enter the tunnel's host and port in the device settings.

## Notes

- **Security:** the Teltonika protocol identifies devices only by IMEI and does not encrypt data. Register only IMEIs you own, and restrict the port to your operator's address ranges if possible.
- **Resent data:** the listener acknowledges a packet only after storing it. If the database is unavailable, the device keeps the records and sends them again. Records that arrive twice are stored only once.
- **No GPS fix:** records without a GPS fix (0, 0) update "last seen" but are not stored as positions.
