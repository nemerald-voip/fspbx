local scripts = "resources/freeswitch_scripts/"
package.path = scripts .. "?.lua;" .. package.path
local json = require("resources.functions.lunajson")
local uuid = "4530b547-b62f-467e-b70f-e7490628963e"
local function check(changes, expected_code, expected_command)
    argv = {uuid, expected_code}
    local channel = {["Unique-ID"] = uuid, variable_current_application = "rxfax",
        variable_fax_t38_status = "negotiated", variable_fax_success = "0", variable_fax_result_code = "48"}
    for key, value in pairs(changes) do channel[key] = value end
    local issued
    freeswitch = { API = function() return { execute = function(_, command, argument)
        if command == "uuid_dump" then
            assert(argument == uuid .. " json")
            return changes.missing and "-ERR No such channel!" or json.encode(channel)
        end
        assert(not issued)
        issued = command .. " " .. argument
    end } end }
    dofile(scripts .. "fax_failure.lua")
    assert(issued == expected_command, tostring(issued))
end

check({}, nil, "sched_api +2 " .. uuid .. " lua fax_failure.lua " .. uuid .. " 48")
check({}, "48", "uuid_kill " .. uuid .. " NORMAL_CLEARING")
check({variable_fax_result_code = "49"}, "48")
for _, changes in ipairs({
    {variable_current_application = "bridge"}, {variable_current_application = "txfax"},
    {variable_fax_t38_status = "off"}, {variable_fax_t38_status = "refused"},
    {variable_fax_success = "1"}, {variable_fax_result_code = "0"},
    {variable_fax_result_code = ""}, {["Unique-ID"] = "other"}, {missing = true},
}) do
    check(changes, nil)
    check(changes, "48")
end
