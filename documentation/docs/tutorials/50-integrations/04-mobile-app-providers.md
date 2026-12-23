---
id: mobile-app-providers
title: Mobile App Settings
slug: /integrations/mobile-app-providers/
sidebar_position: 4
---

# Mobile App Settings

**Advanced → Mobile App Settings** connects accounts to softphone apps and chooses which app new users get. Ringotel is the initial default. An account can use Ringotel and Fonimo at the same time.

The line under the page title summarizes the shared settings, which apply to every app. The page has two tabs:

- **Accounts** lists each account, the app its new users get, and the apps set up there with their app users. Use **Manage** to change one account. Use **Set up** when the account's app for new users isn't set up yet. To find accounts, filter by an app or choose **Needs setup**.
- **Apps** lists every app: whether it's connected, how many accounts have it set up and how many app users it has. Use **Connect** or **Settings** to change an app's defaults, and **Make default** to give new users that app.

## Shared settings

Select **Shared settings** at the top of the page.

- **New app users**: the app for accounts without their own choice. You can only choose an app that is connected. Existing users keep their app.
- **Welcome email**: send a one-time password link instead of the password.
- **User limit**: the most active app users an account can have, counting every app, and the message shown when the limit is reached. Leave the limit blank for no limit.

Download links are set on each app's own settings screen.

## App settings

On the **Apps** tab, select **Settings** for the app, or **Connect** if it isn't connected yet. Each screen lists its sections on the left. The values are the system defaults used when you set up the app for an account or add a connection. Existing organizations, connections and customers keep their own settings; change those from the account.

**Ringotel** covers the API token, defaults for new organizations and connections (transport, port, outbound proxy, registrations, codecs, feature codes and app features), messaging, and the download links in the Ringotel welcome email.

**Fonimo** covers the API connection, defaults for new customers (transport, outbound proxy and chat domain) and optional download links for the Fonimo welcome email.

Secrets such as API tokens and keys are never shown. Leave the field blank to keep the saved value.

## Connect Fonimo

Ask Fonimo for the HTTPS API base URL and credentials for your server. Include the port if required and omit the Swagger documentation path.

1. On the **Apps** tab, select **Connect** for **Fonimo** and open **API**.
2. Enter the **API base URL** and the credentials Fonimo supplied. You can use an **API key**, a **JWT**, or both. Paste the JWT with or without the `Bearer` prefix.
3. Review **New customers** and **Welcome email**, then select **Save**.

To replace a credential, open **Settings** for **Fonimo**, enter the new value and select **Save**. Leave the other field blank to keep its saved value. The server address stays locked while Fonimo customers exist.

If the JWT includes an expiration date, the **API** tab shows it in UTC. Obtain a replacement from Fonimo before that date. To switch back to just the API key, turn on **Remove saved JWT** and select **Save**.

## Set up an app for an account

1. Find the account and select **Manage** (or **Set up**).
2. Select the app on the left. Only connected apps are listed.
3. For **Fonimo**, enter the company name, company email, first and last name, and a new customer username and password. Keep the password for the customer administrator. Choose a **Login domain** of 6 to 30 lowercase letters or digits, such as **acme1234**. Enter the PBX hostname in **SIP domain**. FS PBX adds the **Port** value unless you include a port in the SIP domain. Review the transport and realm, then select **Create customer**.
4. For **Ringotel**, choose **Create a new organization** or **Connect an existing organization**, then follow the steps. See the [Ringotel provisioning guide](./01-ringtotel.md).

If Fonimo reports a conflict or FS PBX cannot confirm creation, pause before submitting again. Give Fonimo support the external ID shown in the message and ask them to confirm the customer UUID and which portal account owns it.

Once set up, the app is listed under **Set up in this account**. To remove an app, select it and select **Delete customer** (Fonimo) or **Remove Ringotel**. Fonimo customers can't be deleted while they have app users. Removing Ringotel deletes the organization, its connections and its app users in Ringotel.

## Choose the app for an account's new users

1. Select **Manage** for the account. **Overview** opens.
2. Under **App for new users**, choose an app, or **System default** to follow Shared settings. Only apps that are set up for the account can be chosen.
3. Optionally set an **Active app users limit** for this account. Leave it blank to use the shared limit.
4. Select **Save**.

You can also select **Make default** next to an app under **Apps in this account**. It saves right away and applies to this account only.

To change several accounts at once, select them in the table and choose **Bulk actions → Set app for new users**. Accounts that haven't set up the chosen app are skipped.

Changing the app leaves existing users with their current app, including deactivated users. To move a user, first set up the new app for the account and select it. Then remove the old app user from the extension and enable the app again. Removing the user deletes the old app login.

## Fonimo usernames

The Fonimo username combines the extension number and the customer's **Login domain**. For example, extension **100** with the login domain **acme1234** signs in as **100@acme1234**. Changing the SIP server leaves the login unchanged.

When you renumber an extension, FS PBX updates the username in the background. Tell the user to sign in with the new username and their existing app password.

## Enable an extension

1. Edit the extension. For Fonimo, enter one valid email address under **Basic Info**.
2. Open **Mobile App** and click **Enable**.
3. Fonimo provisions the extension immediately. For Ringotel, select the connection and click **Submit**.
4. Have the user sign in with the details in the FS PBX welcome email and verify an incoming and an outgoing call.

If **Welcome email** is set to send a password link, the user receives a one-time password link. **Reset Credentials** issues new app credentials. Changing the extension SIP password keeps the app login separate.

Use **Deactivate** to disable app access while retaining the assignment. Use **Activate** to restore access. To manage several extensions, select them and open **Bulk Update → Mobile App**. Existing users keep their assigned provider. Review the completion message for skipped or failed extensions.

Fonimo supports provisioning and calling in this integration. Ringotel-specific controls such as device management, presence and messaging are available only for Ringotel users.
