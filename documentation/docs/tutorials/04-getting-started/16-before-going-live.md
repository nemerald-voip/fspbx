---
id: before-going-live
title: Before Going Live
slug: /getting-started/before-going-live/
sidebar_position: 16
---

# Before Going Live

Use this checklist before directing customer calls to FS PBX. Run the call checks for each **Tenant (aka Domain)** and location you are putting into service. Keep the previous call destination handy in case you need to switch back.

## Check calls from the user's phone

- [ ] Confirm the expected phones appear in [Registrations](07-understanding-registrations.md). Call between extensions and verify two-way audio.
- [ ] [Call a mobile phone and call back](15-making-your-first-external-call.md). Check the number displayed, hold and resume, then transfer a call to a colleague. Repeat from a remote phone if staff work off site.
- [ ] Call each published number from outside. Verify the correct team answers. Try each [menu option](../05-configuration/19-virtual-receptionists.md) and check the [ring group's unanswered destination](../05-configuration/20-ring-groups.md) where applicable.
- [ ] Check the Tenant's time zone, [opening hours and holiday rules](../05-configuration/18-business-hours.md). Verify the open and closed destinations without changing the server clock.
- [ ] Leave a [voicemail](08-voicemail-basics.md). Have the intended recipient play it back and check any requested email notification.

## Confirm emergency arrangements

- [ ] Confirm emergency service, the callback number and the physical address for each location with your carrier. Check [Emergency Caller ID](13-setting-up-caller-id.md#check-emergency-caller-id-separately) and the [emergency route](14-outbound-routes.md#plan-emergency-calling-separately).
- [ ] Follow the carrier's approved testing procedure. Call the callback number from an ordinary outside phone to verify someone can answer it. Resolve any mismatch before relying on the service.

## Check access and recovery

- [ ] Sign in using the intended HTTPS address. Confirm your updated administrator credentials work, [send a test email](03-email-settings.md#3-send-a-test-email), and set up [two-factor authentication](../05-configuration/enable-2fa.md).
- [ ] Sign in as a regular [user](10-users.md) in a separate browser session. Confirm they can reach the intended features and see only the Tenants they should manage.
- [ ] Check the [SIP Firewall](../07-firewall-configs/02-sip-firewall.md) for blocked sites. Review which destinations employees can dial and remove any unintended access to international calling.
- [ ] Enable [full backups](../05-backup-and-restore.md#prepare-before-a-failure), verify that a recent backup exists and keep a copy off the PBX. Test recovery on an isolated server.
- [ ] For a redundant pair, verify the [scheduled job owner](/docs/configuration/scheduled-jobs/server-ownership/) and test calls through each server separately.

## Switch over and verify

Record the carrier's current routing and who can restore it. When the checks pass, direct live traffic to the new destination. Immediately call the main number from outside, make an outgoing call, and confirm both in [Call History](../09-troubleshooting/03-call-history.md). If callers cannot reach the business, restore the previous working destination while you investigate.
