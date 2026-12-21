<?php

return [
    ['topic' => 'Back-of-the-envelope estimation', 'difficulty' => 3,
        'stem' => 'A service has 100 million daily users. Each makes 10 reads and 1 write a day, and a write stores 1 KB. Estimate the average and peak requests per second, and the storage for 5 years.',
        'expected' => <<<'MD'
Round a day to 100,000 seconds.

- **Reads:** 100M × 10 / 100,000 = **10,000 per second**. At a peak of 3× the average: about 30,000.
- **Writes:** 100M × 1 / 100,000 = **1,000 per second**. Peak: about 3,000.
- **Storage:** 100M × 1 KB = 100 GB a day. Over 5 years (about 1,800 days): **180 TB**. With 3 copies: about 540 TB.

**What it means:** reads are 10 times the writes, so add a cache and read replicas. 180 TB is too much for one ordinary database server, so plan for sharding.
MD,
        'explanation' => 'State your assumptions and round hard: nobody checks the third digit. The last part is what earns points, because each number should lead to a design decision.'],
    ['topic' => 'Tail latency and fan-out', 'difficulty' => 4,
        'stem' => 'A page calls 100 services in parallel and waits for all of them. Each answers within 1 second 99% of the time. About how many page loads take longer than 1 second?',
        'options' => [['About 1%', false], ['About 10%', false], ['About 63%', true], ['About 99%', false]],
        'explanation' => 'The chance that all 100 are fast is 0.99¹⁰⁰ ≈ 37%, so about 63% of loads wait for a slow one. Rare slowness becomes normal at scale. Fixes: send a second request when the first is late, return partial results after a timeout, and call fewer services.'],
    ['topic' => 'Consistent hashing', 'difficulty' => 4,
        'stem' => 'You spread keys over 10 cache servers with `hash(key) % 10` and add an 11th server. What happens, and how does consistent hashing help?',
        'options' => [
            ['About 9% of the keys move, and consistent hashing reduces that to 0', false],
            ['About 91% of the keys move to another server. With consistent hashing, only about 9% move', true],
            ['No keys move, but the new server stays empty', false],
            ['All keys are lost in both cases', false]],
        'explanation' => 'With modulo, a key stays only if both remainders are equal, which is true for about 1 in 11. The sudden cache misses can overload the database. On a hash ring, the new server takes only its share, 1/11. Give each server many virtual points on the ring, so the load is even.'],
    ['topic' => 'Quorums', 'difficulty' => 4,
        'stem' => 'Data is stored on N = 5 replicas. A write waits for W of them, and a read asks R of them. Which setting makes every read overlap the latest successful write and still works when any 2 replicas are down?',
        'options' => [['W = 5, R = 1', false], ['W = 2, R = 2', false], ['W = 4, R = 2', false], ['W = 3, R = 3', true]],
        'explanation' => 'Overlap needs W + R > N, and surviving 2 failures needs both W and R to be at most 3. Only 3 and 3 fits. Overlap alone is still not full linearizability: parallel writes and failed partial writes need versions and read repair.'],
    ['topic' => 'Isolation levels and anomalies', 'difficulty' => 5,
        'stem' => 'At least one doctor must stay on call. Two doctors on call open the app together. Each transaction checks "are at least 2 on call?", sees 2, and removes its own doctor. Now nobody is on call. What is this anomaly, and does snapshot isolation prevent it?',
        'options' => [
            ['A dirty read; snapshot isolation prevents it', false],
            ['A lost update; snapshot isolation prevents it', false],
            ['Write skew; snapshot isolation does not prevent it', true],
            ['A phantom read; READ COMMITTED prevents it', false]],
        'explanation' => 'Both read the same rows but change **different** ones, so no write conflict is detected. Fix it with SERIALIZABLE, by locking the rows you read (`SELECT … FOR UPDATE`), or by storing the count in one row that both must update. Double booking has the same shape.'],
    ['topic' => 'Composite and covering indexes', 'difficulty' => 4,
        'stem' => 'The query is `WHERE tenant_id = ? AND created_at > ? AND status = ? ORDER BY created_at LIMIT 50`. Which index is best?',
        'options' => [
            ['`(created_at, tenant_id, status)`', false],
            ['`(tenant_id, status, created_at)`', true],
            ['`(tenant_id, created_at, status)`', false],
            ['Three separate indexes, one per column', false]],
        'explanation' => 'Put equality columns first and the range or sort column last. The database then jumps to the tenant and status, reads rows already sorted by date, and stops after 50. In the third option, the range on `created_at` comes before `status`, so rows with other statuses are read and thrown away.'],
    ['topic' => 'Hot partitions and resharding', 'difficulty' => 5,
        'stem' => 'Orders are sharded by `seller_id`. During a sale, one large seller creates 40% of all orders, and its shard is overloaded. How do you fix it now, and in the long term?',
        'expected' => <<<'MD'
**Now**
- Confirm the cause: compare requests per shard and per key.
- Protect the shard: limit requests for this seller, cache its reads, and queue writes that can wait.
- Move other sellers off the hot shard, or give this seller its own.

**Long term**
- **Split large sellers:** use `seller_id + bucket`, where bucket is `hash(order_id) % 16`, only for sellers marked as large. A read for one seller then asks 16 places and merges the results.
- Keep a **directory** that maps a seller to its shards, so data can move without changing the hash function.
- Serve seller reports from a **separate read model** fed by events, so they do not touch the order shards.

**Moving data safely:** write to old and new, copy the history, compare both, switch reads, then stop writing to the old place.
MD,
        'explanation' => 'Adding shards alone does not help, because one key still lives on one shard. Say the trade-off aloud: buckets spread the writes but make reads for one seller more expensive.'],
    ['topic' => 'Replication lag', 'difficulty' => 4,
        'stem' => 'A user edits their profile, the page reloads, and the old data is shown. A minute later it is right. Reads go to replicas. Explain the cause and give at least three fixes with their costs.',
        'expected' => <<<'MD'
**Cause:** the write went to the leader, and the next read went to a replica that had not received it yet. The user has lost "read your own writes" consistency.

**Fixes**
1. **Read from the leader for a short time** after a user writes, such as 10 seconds. Simple, but adds load to the leader.
2. **Read your own profile from the leader**, and other profiles from replicas. Cheap when people mostly view others.
3. **Track the position.** Return the log position of the write, and use only a replica that has reached it. Exact, but more complex.
4. **Synchronous replication.** Correct, but each write waits for the replica, and a slow replica slows all writes.
5. **Update the screen with the submitted data.** Hides the problem on this device only.

I would start with option 2, and add 1 for other pages the user can edit.
MD,
        'explanation' => 'Also mention "moving backwards in time": two reads can hit replicas with different lag. Send a user to the same replica each time to avoid it. Monitor the lag and take slow replicas out of use.'],
    ['topic' => 'Thundering herd and cache stampede', 'difficulty' => 4,
        'stem' => 'A cached homepage query takes 3 seconds and expires every 10 minutes. At each expiry the database is overloaded for a few seconds. Why, and what do you do?',
        'expected' => <<<'MD'
**Why:** when the entry expires, every request misses at the same time. For 3 seconds, all of them run the same slow query. This is a cache stampede.

**Fixes, usually combined**
- **One rebuild at a time:** the first request takes a short lock (such as `SET key NX PX 5000` in Redis) and rebuilds. The others wait or get the old value.
- **Serve old data while refreshing:** keep a soft expiry inside the value. After it passes, one worker refreshes in the background and users still get the old copy.
- **Refresh early:** a scheduled job rebuilds the entry before it expires.
- **Random expiry times**, so that many keys do not expire together.
- **Make the query faster**, because the cache only hides the problem.

For a homepage I would serve old data and refresh in the background: nobody waits, and data a few seconds old is fine.
MD,
        'explanation' => 'The lock needs an expiry, or a crashed worker blocks the rebuild forever. Do not mix this up with **penetration**, which is requests for keys that do not exist: cache the empty result or use a Bloom filter.'],
    ['topic' => 'Cache invalidation and consistency', 'difficulty' => 5,
        'stem' => 'With cache-aside, a write updates the database and then deletes the cache key. How can the cache still end up with old data?',
        'options' => [
            ['It cannot, because deleting is always safe', false],
            ['Only when the cache server restarts', false],
            ['A reader misses and loads the old row before the update, then stores it in the cache after the delete', true],
            ['Only when two writers update different rows', false]],
        'explanation' => 'The window is small but real, and the old value stays until it expires. Always set an expiry. For more safety, delete again after a short delay, store a version with the value, or delete keys from the database change log. Updating the cache instead of deleting is worse: two parallel writers can store values in the wrong order.'],
    ['topic' => 'CAP theorem and PACELC', 'difficulty' => 4,
        'stem' => 'Which statement about the CAP theorem is the most accurate?',
        'options' => [
            ['You choose any two of consistency, availability and partition tolerance for normal operation', false],
            ['When the network splits, a system must give up either consistency or availability. Without a split it can have both', true],
            ['SQL databases are always CA', false],
            ['An AP system can never return the latest data', false]],
        'explanation' => 'Partitions happen whether you choose them or not, so "pick two" is misleading. PACELC adds the everyday trade-off: even without a partition, stronger consistency costs latency. Choose per feature: payments need consistency, and like counts need availability.'],
    ['topic' => 'Transactional outbox', 'difficulty' => 5,
        'stem' => 'An order service saves an order and then publishes `OrderCreated`. Sometimes the order exists but the event never arrives. Explain why, and design a reliable solution.',
        'expected' => <<<'MD'
**Why:** the database and the message broker are two systems. A crash between the two steps loses the event. Publishing first is no better: the event could exist for an order that was rolled back. This is the dual-write problem.

**Transactional outbox**
1. In **one database transaction**, insert the order **and** a row in an `outbox` table.
2. A relay reads unsent rows in order and publishes them. It polls the table or reads the database change log.
3. After the broker confirms, mark the row as sent.

**Consequences**
- The relay can crash after publishing and before marking, so an event can be sent **twice**. Consumers must be idempotent: store processed event ids, or use a unique key.
- Use the order id as the message key, to keep the events of one order in sequence.
- Delete old rows, and alert when the oldest unsent row gets too old.
MD,
        'explanation' => 'Polling is simple and adds some delay. Reading the change log (for example with Debezium) is faster but is one more system to run. Two-phase commit is the usual wrong answer: many brokers do not support it, and it blocks when the coordinator fails.'],
    ['topic' => 'Saga pattern', 'difficulty' => 5,
        'stem' => 'A trip booking reserves a flight, a hotel and a car in three services, then takes payment. How do you handle a failure at the third step without a distributed transaction?',
        'expected' => <<<'MD'
Use a **saga**: a sequence of local transactions, each with a step that undoes it.

| Step | Undo |
|---|---|
| Hold flight | Release flight |
| Hold hotel | Release hotel |
| Hold car | Release car |
| Take payment | Refund |
| Confirm all | none, retry until done |

If the car fails, release the hotel, then the flight, and mark the trip as failed.

**Decisions**
- **An orchestrator** (one service that stores the state and calls each step) is easier to follow and debug here than services reacting to each other's events.
- **Hold first, confirm last.** Holds expire by themselves, so a lost undo call heals.
- Put the step that is hardest to undo, the payment, as late as possible.
- Every call has an idempotency key, because steps and undo steps are retried.
- Show "booking in progress" to the user: other people can see the intermediate states.
MD,
        'explanation' => 'A saga gives up isolation, so mention what others may see in between. An undo is a new business action (a refund, not a deletion), and it must be able to succeed eventually: after enough retries, alert a person.'],
    ['topic' => 'Idempotency and exactly-once', 'difficulty' => 5,
        'stem' => 'A mobile client times out while paying and tries again. How do you make sure the customer is charged once? Describe the table and the flow.',
        'expected' => <<<'MD'
The client creates a random **idempotency key** for each payment attempt and sends the same key on every retry.

**Table:** `idempotency_keys(user_id, key, request_hash, status, response, created_at)` with a **unique index on (user_id, key)**.

**Flow**
1. Insert the row with status `processing`. The unique index lets only one request win.
2. If the row exists:
   - `completed`: return the stored response.
   - `processing`: return 409 and ask the client to try again shortly.
   - a different `request_hash`: return 422, because the key was reused for another payment.
3. The winner calls the payment provider and **passes the key on**, so the provider also removes duplicates.
4. Save the payment and the response in one transaction, and set `completed`.

**Crash after step 3:** a job finds old `processing` rows and asks the provider for the result by key. Never guess, and never charge again blindly.
MD,
        'explanation' => '"Check, then insert" without the unique index is a race: two retries can both see nothing. True exactly-once delivery does not exist between systems. What you build is at-least-once delivery with idempotent handling.'],
    ['topic' => 'Pagination: offset vs cursor', 'difficulty' => 4,
        'stem' => 'A feed uses `ORDER BY created_at DESC LIMIT 20 OFFSET 100000`. It is slow, and users sometimes see the same post twice. What is the best fix?',
        'options' => [
            ['Add an index on `created_at` and keep the offset', false],
            ['Raise the page size to 100', false],
            ['Cache every page', false],
            ['Use a cursor: `WHERE (created_at, id) < (?, ?) ORDER BY created_at DESC, id DESC`, with an index on both', true]],
        'explanation' => 'An offset reads and throws away 100,000 rows, even with an index, and new posts push rows onto the next page. A cursor continues from the last row seen, at a constant cost. The `id` separates posts with the same time. The cost: you cannot jump to page 500. In MySQL, check the plan with `EXPLAIN`; the form `created_at < ? OR (created_at = ? AND id < ?)` is sometimes optimized differently.'],
    ['topic' => 'Retries with exponential backoff and jitter', 'difficulty' => 4,
        'stem' => 'A service was down for 30 seconds. It restarts, immediately fails again, and this repeats. Every client retries 3 times, after exactly 1, 2 and 4 seconds. What is happening?',
        'options' => [
            ['A retry storm: retries multiply the load and arrive together. Add jitter, a retry budget and a circuit breaker', true],
            ['The service has a memory leak. Restart it more often', false],
            ['The timeouts are too long. Remove them', false],
            ['The clients should retry more times to get through', false]],
        'explanation' => 'Three retries can turn normal traffic into four times as much, and fixed waits keep clients in step. Random jitter spreads them out. With several layers that each retry 3 times, the bottom service can get 4 × 4 × 4 = 64 calls for one request, so retry in one layer only. Only retry calls that are safe to repeat.'],
    ['topic' => 'Design a URL shortener', 'difficulty' => 4,
        'stem' => 'Design a URL shortener with 100 million new links a month and 100 reads for each write. Cover the key generation, storage, redirects and click counts.',
        'expected' => <<<'MD'
**Numbers:** 100M a month is about 40 writes and 4,000 reads per second, with peaks of about 3×. In 5 years: 6 billion links × 500 bytes = 3 TB.

**Key:** 7 characters from 62 give 3.5 trillion keys.
- **Counter + base 62:** each server takes a block of 1,000 numbers from a central counter. No collisions. Mix the number first, so links cannot be guessed in order.
- **Hash of the URL, shortened:** needs a check for collisions on every write.
- I choose the counter with blocks.

**Storage:** lookups are only by key, so a key-value store fits: `short_key → long_url, user_id, created_at, expires_at`, sharded by key.

**Redirect:** load balancer → app → Redis → database. Popular links give a high cache hit rate. Cache missing keys for a short time too.
- **301** is cached by browsers: fast, but you lose click counts.
- **302** sends each click to you. I choose 302, because analytics is required.

**Clicks:** send an event to a queue and add them up in batches. Never update a counter during the redirect.

**Also:** limit creation per user, check links against a malware list, and check custom names with a unique index.
MD,
        'explanation' => 'Follow-ups to prepare: What if the counter service fails? (Servers continue with their blocks, and unused numbers are simply lost.) How do links expire? (Check when reading, and delete with a background job.) What about one viral link? (Keep it in memory on the app servers, or use a CDN.)'],
    ['topic' => 'Design a rate limiter', 'difficulty' => 4,
        'stem' => 'Design a rate limiter for a public API: 100 requests a minute per user, over 20 servers. Compare the algorithms, and explain how to avoid race conditions.',
        'expected' => <<<'MD'
| Algorithm | Good | Bad |
|---|---|---|
| Fixed window | One counter | Up to 2× the limit around the edge of a window |
| Sliding log | Exact | Stores each request time |
| Sliding window counter | Two counters, close to exact | An estimate |
| **Token bucket** | Two values, allows short bursts | Two numbers to tune |

I choose a **token bucket**: capacity 100, refilled at 100 / 60 tokens a second.

**Shared state:** keep `tokens` and `last_refill` in Redis for each user, because each request can hit any server.

**Race condition:** "read, calculate, write" from two servers can both use the last token. Run the whole step as one **Lua script**, which Redis executes atomically. Use the Redis clock, not the clocks of the servers.

**Response:** 429 with `Retry-After`, and headers with the limit and what is left.

**If Redis is down:** let requests through with a rough local limit, so the limiter does not take down the API. For login attempts, block instead.
MD,
        'explanation' => 'Place it in the API gateway, before expensive work. Reduce the extra Redis call by letting each server take a few tokens at a time, at the price of being slightly less exact. Limit by API key or user: many people can share one IP address.'],
    ['topic' => 'Design a chat application', 'difficulty' => 5,
        'stem' => 'Design one-to-one and small group chat with delivery receipts, online status and history on several devices.',
        'expected' => <<<'MD'
**Connection:** each device keeps a **WebSocket** to a gateway server. A registry (Redis) maps user and device to a gateway.

**Sending**
1. The client sends the message with its own unique `client_id`.
2. The chat service stores it and gives it a **sequence number per conversation**.
3. It answers "sent" (one tick).
4. It finds each recipient's gateways and delivers. Offline devices get a push notification.
5. The recipient's device confirms (delivered), and later sends "read up to number N".

**Storage:** partition by `conversation_id` and sort by sequence number. A wide-column store such as Cassandra fits: many writes, and reads of the latest page.

**Order and duplicates:** order by sequence number, not by the clocks of phones. `client_id` removes duplicates from retries.

**Several devices and coming back online:** each device remembers its last number per conversation and asks for everything after it. The live connection is only a shortcut: this sync is what makes it reliable.

**Online status:** a heartbeat every 30 seconds with an expiry. Send changes only to people who have the chat open.

**Failure:** when a gateway dies, its clients reconnect elsewhere after a random delay, then sync.
MD,
        'explanation' => 'Follow-ups: groups of 100,000 (do not push to all; members fetch when they open the group), end-to-end encryption (the server stores only encrypted text, so it cannot search), and media (upload to object storage and send a link).'],
    ['topic' => 'Design a news feed', 'difficulty' => 5,
        'stem' => 'Design a home feed for 300 million users. Some accounts have 50 million followers. How do you build the feed, and what do you do about those accounts?',
        'expected' => <<<'MD'
**Two basic options**
- **On write (push):** copy each new post id into the stored feed of all followers. Reading is fast, but a post to 50 million followers means 50 million writes.
- **On read (pull):** collect recent posts from all followed accounts when the feed opens. Posting is cheap, but reading is slow.

**Combine them**
- Normal accounts: push.
- Very large accounts: do not push. Merge their recent posts when a follower reads.
- Users who have not opened the app for weeks: do not push. Build their feed when they return.

**Flow:** post service → queue → workers write the post id to Redis, one sorted list per user with about the last 800 ids. Reading loads the list, adds posts from large accounts, **ranks** them, and loads the post details from a cache.

**Pages:** use a cursor, so new posts do not shift the page.

**Deletes and blocks:** the feed stores only ids, so filter deleted or blocked posts while loading details. No need to clean millions of lists.

**Consistency:** a delay of a few seconds is fine, but users must see **their own** post at once, so add it from the post service.
MD,
        'explanation' => 'Give the arithmetic: at 100,000 writes a second, a post to 50 million followers takes over 8 minutes. That number justifies the mixed design. Losing Redis is not fatal, because feeds can be rebuilt from posts and follows.'],
    ['topic' => 'Design a payment system', 'difficulty' => 5,
        'stem' => 'Design the payment part of an online shop that uses an external payment provider. Focus on being correct when things fail.',
        'expected' => <<<'MD'
**Principles:** never lose a payment, never charge twice, and be able to explain every cent.

**States:** `created → processing → succeeded | failed`, and later `refunded`. Allow only valid changes, and check the current state in the UPDATE itself.

**Flow**
1. The shop creates a payment with an **idempotency key**.
2. The customer enters the card on the **provider's page**, so card numbers never reach our servers. This keeps the security audit (PCI DSS) small.
3. The provider's **webhook** gives the final result. Verify its signature, store the event id with a unique index, and accept it more than once and out of order.
4. The browser's return page only shows the status. It never decides it.

**Ledger:** use double entry. Each movement writes two rows that sum to zero. Rows are only added, and mistakes are fixed with a new entry. Store amounts as whole cents, never as floating point.

**Unknown result:** a timeout does **not** mean failure. Keep `processing`, and ask the provider by key.

**Reconciliation:** each day, compare the ledger with the provider's report, and send differences to a person.

**Events:** use an outbox to tell the order service.
MD,
        'explanation' => 'This is a consistency question, not a scale question: even large shops have only hundreds of payments a second, so one relational database with transactions is right. Reconciliation is the part most candidates forget.'],
    ['topic' => 'Design a ride-sharing service', 'difficulty' => 5,
        'stem' => 'Design matching riders with nearby drivers. A million drivers send their position every 4 seconds. How do you find drivers near a point, and make sure a driver gets only one ride?',
        'expected' => <<<'MD'
**Load:** 1M / 4 = **250,000 position updates a second**. Only the latest position matters for matching, so keep it in memory and not in the main database. Send the history to a stream for later use.

**Finding nearby drivers:** divide the map into cells (geohash, S2 or H3).
- Keep `cell → set of available drivers` in Redis, sharded by region.
- For a request, read the rider's cell **and its neighbours**, since the nearest driver can be just over the border. Widen the search if there are too few.
- Remove drivers with no update for 15 seconds.

**Choosing:** sort the candidates by **travel time** on the road, not by straight distance.

**One ride per driver:** an atomic change decides:
`UPDATE drivers SET status = 'offered', ride_id = ? WHERE id = ? AND status = 'available'`.
One changed row means you got the driver. The offer ends after 10 seconds, and the next driver is asked.

**Ride states:** `requested → offered → accepted → started → finished`, or `cancelled`, stored in a relational database.

**Busy areas:** collect requests for 1 to 2 seconds and match them as a group, for a lower total waiting time.
MD,
        'explanation' => 'Follow-ups: cells in a city centre are crowded (use smaller cells there), a whole region fails (each region works by itself, and drivers send positions again within seconds), and surge pricing (count requests and drivers per cell).'],
    ['topic' => 'Design search autocomplete', 'difficulty' => 4,
        'stem' => 'Design suggestions for a search box: the top 10 completions for each typed prefix, in under 100 ms, based on what people search for.',
        'expected' => <<<'MD'
**Main idea:** calculate the answers ahead of time, so a request is a single lookup.

**Building**
1. Log searches (a sample is enough) to a stream.
2. Count them every hour, and give recent ones more weight.
3. Build a **trie** where each node stores its **top 10** completions. Without that, each request would walk a whole subtree.
4. Remove blocked phrases, then publish the new version and switch to it in one step.

**Serving**
- Keep the trie in memory, or as `prefix → top 10` in a key-value store.
- Shard by prefix ranges **according to load**, because many more searches start with "s" than with "x".
- Cache short prefixes in the CDN and in the browser.

**Client:** wait about 100 ms after a key press, cancel old requests, and ignore answers that arrive late, or old suggestions replace new ones.

**New trends:** keep a small, separate list of the last few minutes, and merge it into the results.

**Typing mistakes:** if there are few results, search again with an edit distance of 1.
MD,
        'explanation' => 'Mention privacy: only suggest phrases that many different people searched for, or a personal search could be shown to others. The delay in the client reduces traffic more than any server change.'],
    ['topic' => 'Design a file storage service', 'difficulty' => 5,
        'stem' => 'Design a service that syncs files between a user\'s devices and handles files of several GB. What happens when the user changes 1 MB of a 2 GB file?',
        'expected' => <<<'MD'
**Split the file** into blocks of about 4 MB, named by the **hash** of their content. A file version is a list of hashes.

**Changing 1 MB of 2 GB:** the client hashes the blocks again and finds 1 or 2 new ones. It asks the server which hashes are missing, uploads only those, and saves a new version. That is about 4 to 8 MB instead of 2 GB.

**Parts**
- **Metadata service** with a relational database: files, folders, versions, shares. It needs transactions.
- **Block storage:** object storage. Clients upload and download directly with short-lived signed links.
- **Notifications:** a long-lived connection says "something changed", and the device asks for changes after its last cursor.

**Upload order:** store the blocks first, then the metadata. The other way round, others could see a file whose blocks are missing.

**Conflicts:** send the version the edit is based on. If the server has a newer one, keep both and create a "conflicted copy". Never overwrite silently.

**Resuming:** each block is separate, so a broken upload continues with the missing ones.

**Cleaning up:** count the references to each block, and delete unused ones after a waiting period.
MD,
        'explanation' => 'Inserting a byte at the start shifts every fixed-size block, so all hashes change. Cutting where the content matches a pattern (content-defined chunking) solves that. Sharing blocks **between** users saves space but reveals whether a file already exists, so many services share only within one account.'],
    ['topic' => 'Interview framework', 'difficulty' => 3,
        'stem' => 'How do you use 45 minutes in a system design interview? Give your plan, and the mistakes that most often lead to rejection.',
        'expected' => <<<'MD'
| Minutes | Do |
|---|---|
| 0–5 | **Requirements.** Agree on 3 or 4 features, and say what you leave out. Ask about scale, latency and consistency. |
| 5–10 | **Estimates,** only those that change the design. |
| 10–15 | **API and data model.** |
| 15–25 | **High-level design.** Draw it, and follow one read and one write through it. |
| 25–40 | **Go deep** in two parts: the hardest one, and the one the interviewer asks about. |
| 40–45 | **Failures, monitoring,** and what you would improve. |

**Common mistakes**
- Drawing boxes before asking a question.
- Naming products without a reason. Say "I need lookups by key at 30,000 a second, so a key-value store".
- Designing for a billion users when the question says 10,000.
- Giving only one option. Say what you rejected, and why.
- Talking for 10 minutes without checking: "Should I go deeper here, or move on?"
- Forgetting what happens when a part fails.
MD,
        'explanation' => 'At senior level you are expected to lead: suggest where to go deep, and mention costs and operations without being asked. There is no single right design. The score comes from clear trade-offs.'],
];
