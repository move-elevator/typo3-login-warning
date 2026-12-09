<div align="center">

![Extension icon](Resources/Public/Icons/Extension.png)

# TYPO3 extension `typo3_login_warning`

[![Latest Stable Version](https://typo3-badges.dev/badge/typo3_login_warning/version/shields.svg)](https://extensions.typo3.org/extension/typo3_login_warning)
![TYPO3](https://img.shields.io/badge/TYPO3-12.0%20%7C%2013.0%20%7C%2014.3-orange.svg)
[![Coverage](https://img.shields.io/coverallsCoverage/github/move-elevator/typo3-login-warning?logo=coveralls)](https://coveralls.io/github/move-elevator/typo3-login-warning)
[![CGL](https://img.shields.io/github/actions/workflow/status/move-elevator/typo3-login-warning/cgl.yml?label=cgl&logo=github)](https://github.com/move-elevator/typo3-login-warning/actions/workflows/cgl.yml)
[![Tests](https://img.shields.io/github/actions/workflow/status/move-elevator/typo3-login-warning/tests.yml?label=tests&logo=github)](https://github.com/move-elevator/typo3-login-warning/actions/workflows/tests.yml)
[![License](https://poser.pugx.org/move-elevator/typo3-login-warning/license)](LICENSE.md)

</div>

This extension extends the TYPO3 backend login [warning_mode](https://docs.typo3.org/m/typo3/reference-coreapi/main/en-us/Security/GuidelinesIntegrators/GlobalTypo3Options.html#security-global-typo3-options-warning-mode) functionality to inform about suspicious logins with several features:

- [**New IP**](#newipdetector) based warning to detect logins from new IP addresses
- [**Long Time No See**](#longtimenoseedetector) notification for infrequent users
- [**Out Of Office**](#outofofficedetector) login detection outside defined working hours, holidays, or vacation periods

> [!NOTE]
> Since I was annoyed by the constant login emails from the TYPO3 backend, but the issue of login security is still extremely important, I expanded the standard login notification functions of TYPO3 with some more or less well-known additional features.

## 🔥 Installation

### Requirements

* TYPO3 >= 12.4
* PHP 8.2+

### Composer

[![Packagist](https://img.shields.io/packagist/v/move-elevator/typo3-login-warning?label=version&logo=packagist)](https://packagist.org/packages/move-elevator/typo3-login-warning)
[![Packagist Downloads](https://img.shields.io/packagist/dt/move-elevator/typo3-login-warning?color=brightgreen)](https://packagist.org/packages/move-elevator/typo3-login-warning)

``` bash
composer require move-elevator/typo3-login-warning
```

### TER

[![TER version](https://typo3-badges.dev/badge/typo3_login_warning/version/shields.svg)](https://extensions.typo3.org/extension/typo3_login_warning)
[![TER downloads](https://typo3-badges.dev/badge/typo3_login_warning/downloads/shields.svg)](https://extensions.typo3.org/extension/typo3_login_warning)

Download the zip file from [TYPO3 extension repository (TER)](https://extensions.typo3.org/extension/typo3_login_warning).

### Setup

Set up the extension after the installation:

``` bash
vendor/bin/typo3 extension:setup --extension=typo3_login_warning
```

By default, the [**New IP**](#newipdetector) and [**Long Time No See**](#longtimenoseedetector) detectors are enabled.

## 🧰 Configuration

Configure the extension through the TYPO3 backend:

1. Go to **Settings** → **Extension Configuration**
2. Select **typo3_login_warning**
3. Configure your detectors and notification settings

## 🔎 Detectors

Detectors are used to detect certain login events. If a detector matches, a notification will be sent.

> [!IMPORTANT]
> Only the first matching detector will trigger a notification.

The following detectors are available (in order of execution):

### [NewIpDetector](Classes/Detector/NewIpDetector.php)

Detects logins from new IP addresses and triggers a warning email.

> The user "admin" logged in from a new IP address 192.168.97.5 at the site "EXT:typo3-login-warning Dev Environment".

Only an HMAC-SHA-256 hash of the user/IP combination is stored — never the raw IP address. You can also define a whitelist of IP addresses that will not trigger a warning. 
An IP geolocation lookup and a device information check can be enabled to add more information to the notification email.

> [!IMPORTANT]
> Keep in mind, that this detector stores hashed IP addresses in the database table `tx_typo3loginwarning_iplog` to track known IPs. IPv6 addresses are reduced to their /64 prefix before hashing, so rotating privacy addresses of the same network do not trigger a warning each time. Upgrade note: hashes stored by earlier versions no longer match for IPv6 clients, so each IPv6 user gets one additional notification after the update.


**Configuration Options:**

| Setting | Description | Default     |
|---------|-------------|-------------|
| **Active** | Enable New IP detector | `true`      |
| **Fetch Geolocation** | Enable IP geolocation lookup (opt-in, see [Geolocation](#geolocation)) | `false`     |
| **Geolocation Service** | Service for the geolocation lookup: `ip-api.com` or `InternetData` | `ip-api.com` |
| **InternetData API Key** | Optional key for InternetData, which adds the city on a paid plan | (empty)     |
| **Include Device Information** | Include browser and OS information in notification emails | `true`      |
| **IP Whitelist** | Comma-separated list of whitelisted IPs/networks (supports CIDR notation like `192.168.1.0/24`) | `127.0.0.1` |
| **Affected Users** | Which users should trigger this detector: `All Users`, `Only Admins`, `Only System Maintainers` | `All Users` |
| **Notification Receiver** | Who should receive the notification: `Email Recipients`, `Logged-In User`, `Both` | `Email Recipients` |

> [!NOTE]
> Behind a reverse proxy or load balancer, set `$GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyIP']` correctly. Otherwise TYPO3 reports the proxy address as the client IP, all logins share that single IP and only the first login triggers a notification.

> [!NOTE]
> `127.0.0.1` is whitelisted by default, so local logins never trigger this detector. Replace the whitelist value to change that.

> [!NOTE]
> A login whose client IP cannot be determined never triggers this detector, and no hash is stored for it.

> [!NOTE]
> IP address hashing requires an HMAC key. The extension automatically uses TYPO3's `$GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey']` as fallback. Setting a dedicated random key is recommended so the stored hashes are not tied to the global encryption key. Note that changing the key invalidates all stored hashes — every known IP will trigger one new-IP notification again.

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['typo3_login_warning']['hmacKey'] = 'your-secure-random-key';
```

#### IP log cleanup

The IP log table grows with every new (user, IP) combination — especially when clients change their IPv4 address often. To enforce a retention period, delete entries that have not been seen for a given number of days:

``` bash
vendor/bin/typo3 typo3loginwarning:iplog:cleanup --days 365
```

Use `--dry-run` to only report how many entries would be deleted. The command is schedulable, e.g. via the TYPO3 scheduler "Execute console commands" task.

> [!NOTE]
> After an entry has been deleted, the next login from that IP address triggers a new-IP notification again — that is the intended effect of a retention period.

Entries created by older extension versions (1.0.3 and below) may lack a last-seen timestamp. The cleanup command initializes such legacy entries with the current time instead of deleting them, so they are granted a full retention period before becoming cleanup candidates — otherwise every already-known IP would be reported as new again after the first cleanup run.

#### Geolocation

If `Fetch Geolocation` is enabled, the extension will use the service selected in `Geolocation Service` to fetch geolocation information for the IP address: [ip-api.com](https://ip-api.com/) (the default) or [InternetData](https://internetdata.io/), which is queried over HTTPS and answers the country without a key, the city with a key on a paid plan. Only public IP addresses will be looked up to respect privacy.

> [!WARNING]
> Geolocation lookup is **disabled by default** and is an explicit opt-in: it transfers the login IP address (personal data under GDPR) to the external ip-api.com service, using unencrypted HTTP on the free tier. Before enabling it, check your data protection requirements (third-country transfer, privacy policy, data processing agreement) and note that the free ip-api.com endpoint is limited to non-commercial use. Consider providing your own `GeolocationServiceInterface` implementation (see below) if you need an EU-hosted or TLS-secured provider.

> [!TIP]
> You can implement your own geolocation service by implementing the `GeolocationServiceInterface` and registering it in the DI container.

> [!NOTE]
> Custom detectors are always active once registered. They have no extension configuration entry, so the `Active` toggle only applies to the built-in detectors.

```yaml
services:
  MoveElevator\Typo3LoginWarning\Service\GeolocationServiceInterface:
    alias: Vendor\MyExtension\Service\MyCustomGeolocationService
```

### [LongTimeNoSeeDetector](Classes/Detector/LongTimeNoSeeDetector.php)

Detects logins after a long period of inactivity (default: 365 days).

> The user "admin" logged in again after a long time (643 days) at the site "EXT:typo3-login-warning Dev Environment".

The last completed login of each user is stored in the table `tx_typo3loginwarning_lastlogin` (updated also when the login finishes with multi-factor authentication). Run the database schema update after upgrading. A user without a stored login, such as the first login after the upgrade, never triggers this detector.

**Configuration Options:**

| Setting | Description | Default |
|---------|-------------|---------|
| **Active** | Enable Long Time No See detector | `true` |
| **Threshold Days** | Days of inactivity before triggering | `365` |
| **Affected Users** | Which users should trigger this detector: `All Users`, `Only Admins`, `Only System Maintainers` | `All Users` |
| **Notification Receiver** | Who should receive the notification: `Email Recipients`, `Logged-In User`, `Both` | `Email Recipients` |

### [OutOfOfficeDetector](Classes/Detector/OutOfOfficeDetector.php)

Detects logins outside defined working hours, holidays, or vacation periods. Supports flexible working hours with multiple time ranges per day (e.g., lunch breaks), timezone handling, and comprehensive blocked periods configuration with both full dates and recurring patterns.

> The user "admin" logged in outside office hours at the site "EXT:typo3-login-warning Dev Environment".

**Configuration Options:**

| Setting | Description | Default                        |
|---------|-------------|--------------------------------|
| **Active** | Enable Out Of Office detector | `false`                        |
| **Working Hours** | JSON configuration for working hours. Supports shortcuts: `workday` (Mon-Fri), `weekend` (Sat-Sun). Also supports multiple time ranges per day for lunch breaks. Examples: `{"workday":["09:00","17:00"]}`, `{"workday":["09:00","17:00"],"weekend":["10:00","14:00"]}`, `{"workday":["09:00","17:00"],"friday":["09:00","15:00"]}`, `{"monday":[["09:00","12:00"],["13:00","17:00"]]}` | Business hours (06-20) Mon-Fri |
| **Timezone** | Timezone for working hours. Empty uses the TYPO3 default timezone (`SYS/phpTimeZone`), then `UTC` | Empty                          |
| **Blocked Periods** | Comma-separated list of blocked days or periods. Formats: Full date (`2025-12-25`), recurring date (`12-25`), date range (`2025-07-15:2025-07-30`), recurring range (`12-20:01-05`). Example: `12-25,01-01,2025-07-15:2025-07-30` | Empty                          |
| **Affected Users** | Which users should trigger this detector: `All Users`, `Only Admins`, `Only System Maintainers` | `All Users` |
| **Notification Receiver** | Who should receive the notification: `Email Recipients`, `Logged-In User`, `Both` | `Email Recipients` |

> [!NOTE]
> Upgrade note: the timezone used to default to `UTC`. An empty timezone now falls back to the TYPO3 default timezone (`SYS/phpTimeZone`). Installations that relied on the old default and use a different `SYS/phpTimeZone` must set `UTC` explicitly to keep the working hours unchanged. Times in the working hours JSON are normalized to `HH:MM`, and invalid JSON or invalid times are logged as warning.

### Custom Detectors

> [!TIP]
> You can implement your own detector by implementing the [`DetectorInterface`](Classes/Detector/DetectorInterface.php), extending the [`AbstractDetector`](Classes/Detector/AbstractDetector.php) and registering it in the DI container.

```yaml
services:
  Vendor\MyExtension\Detector\CustomDetector:
    tags:
      - { name: typo3_login_warning.detector, priority: 200 }
```

## 📢 Notification

Notification methods are used to notify about detected login events.

The following notification methods are available:

### [EmailNotification](Classes/Notification/EmailNotification.php)

Sends a warning email to defined recipients. If no recipient is defined, the email will be sent to the address defined in `$GLOBALS['TYPO3_CONF_VARS']['BE']['warning_email_addr']`.

**Global Configuration Options:**
- **Email Recipients**: Email address(es) of the notification recipients (comma-separated)

**Per-Detector Configuration:**

Each detector has its own **Notification Receiver** setting that controls who receives notifications:
- **Email Recipients** (default): Send notification only to configured email recipients
- **Logged-In User**: Send notification only to the logged-in user (requires valid email address)
- **Both**: Send notification to both email recipients and logged-in user

![email.jpg](Documentation/Images/email.jpg)

#### Templates

You can override the email templates located in `Resources/Private/Templates/Email/Default/LoginNotification/`.

```php
$GLOBALS['TYPO3_CONF_VARS']['MAIL']['templateRootPaths'][1000] = 'EXT:my_sitepackage/Resources/Private/Templates/Email/';
```

### Custom Notifiers

> [!TIP]
> You can implement your own notification method by implementing the [`NotifierInterface`](Classes/Notification/NotifierInterface.php) and registering it in the DI container.

```yaml
services:
  Vendor\MyExtension\Notification\SlackNotification:
    tags:
      - { name: typo3_login_warning.notifier }
```

### Event

You can modify the notification by listening to the [`ModifyLoginNotificationEvent`](Classes/Event/ModifyLoginNotificationEvent.php).

```php
use MoveElevator\Typo3LoginWarning\Event\ModifyLoginNotificationEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

#[AsEventListener]
final class CustomNotificationListener
{
     public function __invoke(ModifyLoginNotificationEvent $event): void
     {
         // Example: Prevent notifications for test users
          $user = $event->getUser();
          if (str_starts_with($user->user['username'] ?? '', 'test_')) {
              $event->preventNotification();
              return;
          }
    }
}
```

> [!NOTE]
> Register your event listener via the `AsEventListener` attribute (TYPO3 >= 13) or in your service configuration (see [docs](https://docs.typo3.org/m/typo3/reference-coreapi/12.4/en-us/ExtensionArchitecture/HowTo/Events/Index.html#extension-development-event-listener)).

## 🧑‍💻 Contributing

Please have a look at [`CONTRIBUTING.md`](CONTRIBUTING.md).

## ⭐ License

This project is licensed
under [GNU General Public License 2.0 (or later)](LICENSE.md).