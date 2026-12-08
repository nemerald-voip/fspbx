-- user_record runs during the XML hunt. The route can still change call_direction
-- before a different dialplan (or mod_callcenter) actually bridges this channel.
local api = freeswitch.API()
local hook = "execute_on_pre_bridge_fspbx_recording"
local function mode(value)
    if value == "all" or value == "local" or value == "inbound" or value == "outbound" then
        return value
    end
    return "-"
end

if argv[1] == "prepare" then
    local caller, callee = "-", "-"
    if session:getVariable("user_exists") == "true" then
        callee = mode(session:getVariable("user_record"))
    end
    -- A phone-control callback originates at the PBX, so its SIP From does
    -- not identify the extension that requested the call. Off is explicit.
    local phone_control_mode = session:getVariable("fspbx_phone_control_user_record")
    if phone_control_mode then
        caller = mode(phone_control_mode)
    elseif session:getVariable("from_user_exists") == "true" then
        local user, host = session:getVariable("sip_from_user"), session:getVariable("sip_from_host")
        if user and host then caller = mode(api:execute("user_data", user .. "@" .. host .. " var user_record")) end
    end
    -- Re-evaluate each transfer without exporting recording intent onto other legs.
    local action = ""
    if caller ~= "-" or callee ~= "-" or session:getVariable("record_session") == "true" then
        action = "lua extension_recording.lua bridge " .. caller .. " " .. callee
    end
    session:setVariable(hook, action)
    return
end

local function requested(get, caller, callee)
    if caller == "all" or callee == "all" or get("record_session") == "true" then return true end
    local direction = get("call_direction")
    return direction and direction ~= "-" and (direction == caller or direction == callee)
end

local function archive(id, get)
    local path = get("record_path")
    if not path then
        local root, domain = get("recordings_dir"), get("domain_name")
        if not root or not domain then return end
        path = root .. "/" .. domain .. "/archive/" .. api:execute("strftime", "%Y/%b/%d")
    end
    local name = get("record_name") or (id .. "." .. (get("record_ext") or "wav"))
    return path .. "/" .. name, path, name
end

local function get(key) return session:getVariable(key) end
local agent = argv[1] == "agent"
local uuid = session:get_uuid()
local partner = get("signal_bond") or get("bridge_uuid")
local target, path, name
if agent then
    -- mod_callcenter expanded this path on the member before originating the agent.
    target = get("fspbx_agent_record_file")
elseif argv[1] == "bridge" and requested(get, argv[2], argv[3]) then
    target, path, name = archive(uuid, get)
end
if not target or target == "" then return end

local function recording_on(id, any_file)
    local bugs = api:execute("uuid_buglist", id)
    for fn, file in bugs:gmatch("<function>(.-)</function>%s*<target>(.-)</target>") do
        if fn == "session_record" and (any_file or file == target) then return true end
    end
    return false
end

if agent and partner then
    local function member_get(key)
        local value = api:execute("uuid_getvar", partner .. " " .. key)
        if value and value ~= "" and value ~= "_undef_" and not value:match("^%-ERR") then return value end
    end
    -- If both hooks are about to start this archive, the member owns it so its
    -- CDR, mask keys and recording survive the agent leaving on transfer.
    local caller, callee = (member_get(hook) or ""):match("^lua extension_recording%.lua bridge (%S+) (%S+)$")
    if caller and requested(member_get, caller, callee) and archive(partner, member_get) == target
        and not recording_on(partner, true) then return end
end

local function start()
    -- A transferred recorder is visible in the media-bug list even when the
    -- native record_session same-file lookup no longer sees it on its new leg.
    if recording_on(uuid, not agent) or (partner and recording_on(partner, false)) then return end
    if not agent then
        session:execute("mkdir", path)
        session:setVariable("recording_follow_transfer", "true")
        session:setVariable("record_append", "true")
        session:setVariable("RECORD_ANSWER_REQ", "true")
    end
    session:execute("record_session", target)
    if not agent and recording_on(uuid, false) then
        session:setVariable("record_path", path)
        session:setVariable("record_name", name)
        session:setVariable("record_in_progress", "true")
        session:setVariable("record_session", "true")
        session:execute("bind_digit_action", "local,*5,api:uuid_record," .. uuid .. " mask " .. target .. ",both,self")
        session:execute("bind_digit_action", "local,*6,api:uuid_record," .. uuid .. " unmask " .. target .. ",both,self")
    end
end

-- The two bridge threads can reach their hooks concurrently. Keep the claim
-- only while inspecting and attaching the recorder; later bridges check again.
local key = "fspbx_record_start/" .. target:gsub("%%", "%%25"):gsub("/", "%%2F") .. "/" .. uuid
local claim = api:execute("hash", "insert_ifempty/" .. key)
if claim:match("^%+OK") then
    local ok, err = pcall(start)
    api:execute("hash", "delete_ifmatch/" .. key)
    if not ok then freeswitch.consoleLog("ERR", "[extension recording] " .. tostring(err) .. "\n") end
elseif not claim:find("key already exists", 1, true) then
    freeswitch.consoleLog("ERR", "[extension recording] Could not claim " .. target .. ": " .. claim .. "\n")
end
