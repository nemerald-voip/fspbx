---
id: register-your-first-softphone
title: Register Your First Softphone
slug: /getting-started/register-your-first-softphone/
sidebar_position: 6
---

# Register Your First Softphone

A softphone lets you make and receive calls on a computer or mobile device. This example uses [MicroSIP for Windows](https://www.microsip.org/help) to call extension **101** from **100**. Both extensions belong to the same **Tenant (aka Domain)**. You can run this test before connecting a carrier.

## Get the extension's SIP credentials

1. Select the Tenant and open **Accounts → Extensions**. [Create extensions 100 and 101](05-create-your-first-extension.md) if needed.
2. Edit **100**, select **SIP Credentials**, and click **Show**.
3. Keep **Domain**, **Username**, and **Password** handy. Use the SIP password here. Your voicemail PIN and FS PBX web password serve different purposes.

You also need the address that phones use to reach your PBX. In this example, the Tenant's SIP domain is `acme.example.com` and the server is `pbx.example.com`. Substitute your own values.

## Add the phone in MicroSIP

Open the MicroSIP menu and choose **Add Account**. Use a SIP account for this extension. MicroSIP's **Local Account** is for direct calls between devices.

| MicroSIP field | What to enter for the first phone |
| --- | --- |
| **SIP server** | The reachable PBX address, such as `pbx.example.com`. Use `host:port` if your installation uses a different port. |
| **Username** | The extension's **Username**, here `100`. |
| **Domain** | The exact **Domain** from SIP Credentials, here `acme.example.com`. This is the SIP realm. |
| **Login** | Leave blank to use the same username for authentication. |
| **Password** | The **Password** shown for extension 100. |
| **SIP proxy** | Leave blank when connecting directly to the server. Enter the outbound proxy address if your deployment uses one. |
| **Transport** | Match the transport configured for phones on your PBX. |

For example, with an extension in **Admin Domain**, you can enter `admin.localhost` under **Domain** and `pbx.example.com` under **SIP server**. If the Tenant's domain already points to the PBX, both fields can use that hostname.

The standard FS PBX **internal** SIP profile listens on port `5060` for extension registrations. Use the actual port for your chosen transport. If you use TLS, follow the [FreeSWITCH certificate guide](../05-configuration/15-tls-certificates/02-lets-encrypt-certificate.md) and use a server hostname covered by that certificate.

Click **Save**. In FS PBX, open **Status → Registrations**, click **Refresh**, and search for `100`. Look for MicroSIP in **Agent**. A manually configured softphone needs no entry in **Devices**.

## Make the first call

1. On a second computer, set up MicroSIP with **101** and its own password, or use a [provisioned desk phone](../06-phone-provisioning/01-overview.md). MicroSIP keeps one SIP account active at a time.
2. Call **101** from **100**. Answer and speak from each end. Both people should hear each other.
3. Hang up and call **100** from **101** to check that both phones can receive calls.

If a phone never appears, recheck the realm, server address, port and credentials in [Understanding Registrations](07-understanding-registrations.md). If the call connects but only one person can hear, check the microphone and speaker first, then review [Network Addresses](02-network-settings.md#test-real-calls).
