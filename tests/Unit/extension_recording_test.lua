local script = "resources/freeswitch_scripts/extension_recording.lua"
local hook = "execute_on_pre_bridge_fspbx_recording"
local archive = "/records/acme.test/archive/2026/Dec/04/caller.wav"
local vars, member, writers, starts, bindings, claims, caller_mode
local function reset()
    vars = {domain_name="acme.test", recordings_dir="/records", record_ext="wav", signal_bond="agent"}
    member = {}
    writers, starts, bindings, claims, caller_mode = {}, {}, {}, {}, ""
end

session = {
    get_uuid = function() return "caller" end,
    getVariable = function(_, k) return vars[k] end,
    setVariable = function(_, k, v) vars[k] = v end,
    execute = function(_, app, value)
        if app == "record_session" then
            assert(not writers.caller, "repeated start would toggle the active recording")
            writers.caller = value
            table.insert(starts, value)
        elseif app == "bind_digit_action" then table.insert(bindings, value)
        else assert(app == "mkdir") end
    end,
}
freeswitch = {API = function() return {execute = function(_, app, arg)
    if app == "user_data" then assert(arg == "100@acme.test var user_record"); return caller_mode end
    if app == "strftime" then return "2026/Dec/04" end
    if app == "uuid_getvar" then return member[arg:match("^agent (.+)$")] or "_undef_" end
    if app == "uuid_buglist" then
        return "<media-bugs><media-bug><function>other_bug</function><target>" .. archive
            .. "</target></media-bug>" .. (writers[arg] and ("<media-bug><function>session_record</function><target>"
            .. writers[arg] .. "</target></media-bug>") or "") .. "</media-bugs>"
    end
    assert(app == "hash")
    local op, key = arg:match("^([^/]+)/(.+)$")
    if op == "insert_ifempty" then assert(not claims[key]); claims[key] = true; return "+OK" end
    assert(op == "delete_ifmatch" and claims[key]); claims[key] = nil; return "+OK"
end} end}
local function run(...)
    argv = {...}
    dofile(script)
    assert(not next(claims))
end

reset()
vars.from_user_exists, vars.sip_from_user, vars.sip_from_host = "true", "100", "acme.test"
vars.user_exists, vars.user_record = "false", "all" -- stale callee data after transfer
caller_mode, vars.call_direction = "local", "local"
run("prepare")
assert(vars[hook] == "lua extension_recording.lua bridge local -" and not vars.record_session)
vars.call_direction = "outbound"
run("bridge", "local", "-")
assert(#starts == 0)
vars.user_exists, vars.user_record = "true", "outbound"
run("prepare")
assert(vars[hook] == "lua extension_recording.lua bridge local outbound")
run("bridge", "local", "outbound")
assert(starts[1] == archive and vars.record_path .. "/" .. vars.record_name == archive and #bindings == 2)
run("bridge", "local", "outbound")
assert(#starts == 1 and #bindings == 2)

-- The PBX calls the selected phone first. Its SIP From can identify another
-- directory entry, and its initial local direction can change during routing.
for _, policy in ipairs({"off", "local", "inbound", "outbound", "all"}) do
    for _, direction in ipairs({"local", "inbound", "outbound"}) do
        reset()
        vars.fspbx_phone_control_user_record = policy
        vars.from_user_exists, caller_mode = "true", "all"
        vars.sip_from_user, vars.sip_from_host = "100", "acme.test"
        vars.call_direction = "local"
        run("prepare")
        assert(#starts == 0)
        vars.call_direction = direction
        if vars[hook] ~= "" then
            local caller, callee = vars[hook]:match("^lua extension_recording%.lua bridge (%S+) (%S+)$")
            assert(caller == policy and callee == "-")
            run("bridge", caller, callee)
        end
        assert(#starts == ((policy == "all" or policy == direction) and 1 or 0))
    end
end

reset()
vars.fspbx_phone_control_user_record = "off"
vars.user_exists, vars.user_record = "true", "all"
run("prepare")
assert(vars[hook] == "lua extension_recording.lua bridge - all")
run("bridge", "-", "all")
assert(starts[1] == archive)

reset()
vars.fspbx_phone_control_user_record = "off"
vars.record_session = "true"
run("prepare")
assert(vars[hook] == "lua extension_recording.lua bridge - -" and #starts == 0)
run("bridge", "-", "-")
assert(starts[1] == archive)

reset()
vars.fspbx_agent_record_file, writers.agent = archive, archive
run("agent")
assert(#starts == 0 and not vars.record_name)
writers.caller, writers.agent = archive, nil -- the recorder moved to the surviving channel
run("agent")
run("bridge", "all", "-")
assert(#starts == 0)
writers.caller, writers.agent = nil, "/another/archive.wav"
run("agent")
assert(starts[1] == archive and #bindings == 0)

reset()
vars.fspbx_agent_record_file = archive
member[hook], member.call_direction = "lua extension_recording.lua bridge local -", "local"
member.record_path, member.record_name = "/records/acme.test/archive/2026/Dec/04", "caller.wav"
run("agent")
assert(#starts == 0, "the member should start a simultaneously requested archive")
member.call_direction = "outbound"
run("agent")
assert(starts[1] == archive, "agent-only recording must survive a member direction mismatch")
