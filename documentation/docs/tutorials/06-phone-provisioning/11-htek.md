---
id: htek-provisioning
title: HTEK UC900 Series
slug: /phone-provisioning/htek/
sidebar_position: 11
---

# Set up an HTEK UC900 Series phone

Use this guide for the **UC903, UC923, UC924, and UC926**. You can assign up to four lines, configure the phone's buttons, and choose a custom ringtone from FS PBX.

## Add the phone in FS PBX

1. Select the account that owns the extension. Open **Devices → Create** and enter the **MAC Address** from the phone's label.
2. Choose the **Device Template** that matches the model. For example, select `htek/uc924` for a UC924.
3. Open **Lines** and select the extension under **Ext/Number** for line 1. Add lines 2–4 if needed.
4. If you already have a **Key Template** for this model, select it. Save the device.

## Enter the provisioning server

Find the phone's IP address on its status screen. From a computer on the same network, open that address in a browser and sign in as the phone administrator.

Go to **Management → Auto Provision**. Under **Firmware Upgrade**, enter the following values. Replace `pbx.example.com` with your FS PBX hostname.

| Field | What to enter |
| --- | --- |
| **Upgrade Mode** | **HTTPS** |
| **Config Server Path** | `https://pbx.example.com/prov/` |
| **HTTP/FTP/HTTPS UserName** | FS PBX provisioning username, if required |
| **HTTP/FTP/HTTPS Password** | FS PBX provisioning password, if required |

Keep the trailing slash in **Config Server Path**. The phone supplies its own filename. Leave **Firmware Server Path** unchanged. If your account requires a username and password, use the [provisioning credentials](01-overview.md#provisioning-authentication).

Click **SaveSet**, then **Autoprovision Now**. If that button is unavailable, reboot the phone.

## Check the result

1. In FS PBX, open **Devices** and check that **Last Contact** shows the recent download.
2. Open **Registrations** and look for each assigned extension. If line 1 is missing, edit the device and check **Lines → Advanced Line Settings → Domain**. This is the SIP server address the phone uses for line 1.
3. Call another extension, then have it call you back.

## Configure buttons

Edit the device and open **Function Keys**. Use **Line** for an assigned line, **BLF** to monitor an extension, **Speed Dial** for a frequently called number, **Park & Retrieve** for a parking slot, or **DTMF** to send digits during a call.

| Model | Function key positions |
| --- | --- |
| UC903 | 1–12 |
| UC923 | 1–20 |
| UC924 | 1–28 |
| UC926 | 1–36 |

Use **Expansion Keys** for buttons on an attached expansion module. To reuse the layout on several phones, [create a Key Template](01-overview.md#create-a-key-template). Save your changes and select **Sync** from the device's action menu.

## Choose a custom ringtone

HTEK phones use `ring4.bin` through `ring8.bin` for custom tones. Follow [HTEK's UC900 provisioning guide](https://htekdesk.atlassian.net/wiki/spaces/PHONES/pages/25660908/UC900%2BSeries%2BIP%2BPhones%2BProvisioning) to prepare the file, then upload it to a web server the phone can reach.

Open **Domain Settings** for one account or **Default Settings** for all accounts. In the `provision` category, enable both settings below. This example uses the file `https://files.example.com/ringtones/ring6.bin`.

| Setting name | Example value | What it controls |
| --- | --- | --- |
| `htek_ring_server_path` | `https://files.example.com/ringtones` | The directory containing the ringtone files. Omit the filename. |
| `htek_ring_tones` | `6` | The tone selected under **Settings → Preference → Ring Tones** on the phone. Use the number in the filename. |

For one phone, edit the device and enable the same settings under **Advanced → Device Advanced Settings**.

Save your changes, select **Sync**, and call the phone to check the sound. If line 1 plays a different tone, set `htek_account1_ring_tone` to `0` (Default) so it follows the phone's ringtone. [Contact and alert ringtones take priority](https://www.htek.com/knowledge-base/ringtones/).
