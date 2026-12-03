-- SpanDSP invokes this on receive failure. Recheck the same result after
-- two seconds so a receiver that exits normally can run its hangup hook.
local uuid, expected_code = argv[1], argv[2]
if not (uuid and #uuid == 36 and uuid:match("^%x+%-%x+%-%x+%-%x+%-%x+$")) then
    return
end

local api = freeswitch.API()
local dump = api:execute("uuid_dump", uuid .. " json")
if not dump or dump:sub(1, 1) ~= "{" then return end
local channel = require("resources.functions.lunajson").decode(dump)
local code = channel.variable_fax_result_code
if channel["Unique-ID"] ~= uuid or channel.variable_current_application ~= "rxfax"
    or channel.variable_fax_t38_status ~= "negotiated" or channel.variable_fax_success ~= "0"
    or not (code and code:match("^%d+$") and tonumber(code) > 0) then
    return
end

if not expected_code then
    api:execute("sched_api", "+2 " .. uuid .. " lua fax_failure.lua " .. uuid .. " " .. code)
elseif code == expected_code then
    api:execute("uuid_kill", uuid .. " NORMAL_CLEARING")
end
