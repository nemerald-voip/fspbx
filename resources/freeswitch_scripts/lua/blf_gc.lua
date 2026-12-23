-- Each BLF daemon has its own Lua state. Lua sees a small userdata wrapper,
-- but its finalizer also frees a much larger native FreeSWITCH event.
local pending = 0
local last_collection = os.time()

local function collect_if_due()
    if pending == 0 then return end

    local now = os.time()
    if pending >= 256 or now - last_collection >= 10 then
        collectgarbage("collect")
        pending = 0
        last_collection = now
    end
end

local function processed()
    pending = pending + 1
    collect_if_due()
end

return { processed = processed, idle = collect_if_due }
