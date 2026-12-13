// Helpers for gateway legs in bridge arguments, e.g.
// sofia/gateway/{uuid}/1$1|sofia/gateway/{uuid}/$1
// FreeSWITCH knows FS PBX gateways by UUID, so values keep the UUID.

const UUID = "[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}";

// A gateway UUID followed by the dial string's "/".
export const GATEWAY_UUID_PATTERN = new RegExp(`sofia/gateway/(${UUID})(?=/)`, "gi");

// A bridge to the gateway that dials the matched digits, as outbound routes do.
export const gatewayLeg = (uuid) => `sofia/gateway/${uuid}/$1`;

// Points every leg that uses one gateway at another and keeps the dial strings.
export const replaceGateway = (value, fromUuid, toUuid) => {
    const text = typeof value === "string" ? value : "";

    if (!new RegExp(`^${UUID}$`, "i").test(fromUuid ?? "")) {
        return text;
    }

    return text.replace(new RegExp(`sofia/gateway/${fromUuid}(?=/)`, "gi"), `sofia/gateway/${toUuid}`);
};
