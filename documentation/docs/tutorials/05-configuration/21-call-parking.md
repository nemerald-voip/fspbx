---
id: call-parking
title: Call Parking
slug: /configuration/call-parking/
sidebar_position: 21
---

# Park a call and pick it up from another phone

**Call parking** puts a caller on hold in a numbered place called a *slot*. A coworker can dial that slot from another phone in the same account to take the call. It works well when Reception has a customer on the line for someone in the warehouse and doesn’t know which phone that person will use.

## Hand off a call using a parking slot

In the standard FS PBX setup, you choose an available slot. This example uses **Park 1**, which you dial as `*5901`, including the star.

1. **At Reception**, answer the customer and explain that you’re putting them on hold for the warehouse.
2. Choose an empty slot. Use the phone’s **Transfer** function to transfer the caller directly to `*5901`. If the phone offers transfer types, choose **Blind Transfer**. Complete the transfer.
3. Tell your coworker, “The customer is on Park 1. Dial star 5901.”
4. **At the warehouse phone**, dial `*5901` and press **Send** or **Call**. You should be speaking with the customer. The slot is now free for another call.

If Reception needs to take the call back before the coworker answers, Reception can dial the same slot. If someone already picked up, use the coworker’s extension to reach them.

## Use a Park & Retrieve button

With a parking button, both desks can see which slot to use. On a supported phone such as a Sangoma P-Series, an administrator can open the device’s **Function Keys**, choose **Park & Retrieve** for a spare key, select **Park 1 (5901)**, and label it `Park 1`. Set up the same slot on both phones, then save and sync them. [Configure Sangoma P-Series function keys](../06-phone-provisioning/20-sangoma-p-series.md#configure-function-keys)

During a call, press the available **Park 1** key to park the caller. From the other idle phone, press the occupied **Park 1** key to retrieve the call. Try this once between coworkers so everyone recognizes how the phone shows an occupied slot.

## If your office uses announced slots

Some offices enable automatic slot assignment. With the optional **5900** setup, start an **attended transfer** to `5900`. Listen for the assigned slot, then complete the transfer. If you hear “5901,” tell your coworker to dial `5901`. This setup uses the announced number without a star. Use the parking method configured for your office.
