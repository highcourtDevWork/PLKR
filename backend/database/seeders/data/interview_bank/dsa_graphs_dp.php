<?php

return [
    ['topic' => 'Graph representations', 'difficulty' => 3,
        'stem' => 'A social network has 10 million users with about 200 friends each. You often need "list the friends of X". Which representation fits?',
        'options' => [
            ['An adjacency matrix, because looking up an edge is O(1)', false],
            ['An adjacency list, because the graph is sparse and you read neighbours directly', true],
            ['An edge list, because it uses the least code', false],
            ['A matrix of friend counts', false]],
        'explanation' => 'A matrix needs 10¹⁴ cells, almost all empty, and listing friends scans 10 million of them. An adjacency list takes O(V + E). Use a matrix for small or dense graphs, or when you mostly ask "are X and Y connected?".'],
    ['topic' => 'Grid traversal and multi-source BFS', 'difficulty' => 4,
        'stem' => 'In a grid, 0 is empty, 1 is a fresh orange and 2 is a rotten one. Each minute, rot spreads to fresh oranges up, down, left and right. Return the minutes until none are fresh, or -1 if that never happens.',
        'starter' => 'function minutesToRot(grid) {}',
        'approach' => 'Start a BFS from all rotten oranges at once. Each level of the BFS is one minute. Count the fresh ones to know whether any are left.',
        'code' => <<<'JS'
function minutesToRot(grid) {
  const cells = grid.map((row) => [...row]);
  let current = [];
  let fresh = 0;
  cells.forEach((row, r) => row.forEach((cell, c) => {
    if (cell === 2) current.push([r, c]);
    if (cell === 1) fresh++;
  }));
  let minutes = 0;
  while (current.length > 0 && fresh > 0) {
    const next = [];
    for (const [r, c] of current) {
      for (const [nr, nc] of [[r + 1, c], [r - 1, c], [r, c + 1], [r, c - 1]]) {
        if (cells[nr]?.[nc] !== 1) continue;
        cells[nr][nc] = 2;
        fresh--;
        next.push([nr, nc]);
      }
    }
    current = next;
    minutes++;
  }
  return fresh === 0 ? minutes : -1;
}
JS,
        'explanation' => '**Time** O(m × n), **space** O(m × n). A separate BFS from each rotten orange is O((m × n)²). Mark a cell when you add it to the queue, not when you take it out, or it is added more than once. A grid with no fresh oranges must return 0.'],
    ['topic' => 'BFS and DFS', 'difficulty' => 4,
        'stem' => 'Change `begin` into `end` one letter at a time, where every step must be a word in `words`. Return the number of words in the shortest chain, including both ends, or 0.',
        'starter' => 'function wordLadder(begin, end, words) {}',
        'approach' => 'Each word is a node, and edges join words that differ in one letter. The shortest path in a graph without weights is a BFS. Generate neighbours by trying all 26 letters in every position.',
        'code' => <<<'JS'
function wordLadder(begin, end, words) {
  const unused = new Set(words);
  if (!unused.has(end)) return 0;
  let current = [begin];
  let length = 1;
  while (current.length > 0) {
    const next = [];
    for (const word of current) {
      if (word === end) return length;
      for (let i = 0; i < word.length; i++) {
        for (const letter of 'abcdefghijklmnopqrstuvwxyz') {
          const candidate = word.slice(0, i) + letter + word.slice(i + 1);
          if (unused.delete(candidate)) next.push(candidate);
        }
      }
    }
    current = next;
    length++;
  }
  return 0;
}
JS,
        'explanation' => '**Time** O(N × L² × 26) for N words of length L, **space** O(N × L). Comparing every pair of words costs O(N² × L), which is worse for long lists. DFS finds a chain but not the shortest one. **Follow-up:** searching from both ends meets in the middle and visits far fewer words.'],
    ['topic' => 'Topological sort', 'difficulty' => 4,
        'stem' => 'There are `n` tasks from 0 to n - 1. A pair `[a, b]` means b must be done before a. Return a valid order, or an empty array if there is none.',
        'starter' => 'function taskOrder(n, pairs) {}',
        'approach' => 'Count how many tasks each one waits for. Repeatedly take a task that waits for nothing, and lower the counts of the tasks that depend on it.',
        'code' => <<<'JS'
function taskOrder(n, pairs) {
  const unlocks = Array.from({ length: n }, () => []);
  const waiting = new Array(n).fill(0);
  for (const [task, before] of pairs) {
    unlocks[before].push(task);
    waiting[task]++;
  }
  const order = [];
  for (let task = 0; task < n; task++) if (waiting[task] === 0) order.push(task);
  for (let i = 0; i < order.length; i++) {
    for (const task of unlocks[order[i]]) {
      if (--waiting[task] === 0) order.push(task);
    }
  }
  return order.length === n ? order : [];
}
JS,
        'explanation' => '**Time** O(V + E), **space** O(V + E). If the order is too short, the remaining tasks form a cycle: this is also the simplest way to detect a cycle in a directed graph. **Follow-up:** to find the fewest rounds when tasks run in parallel, process the queue level by level.'],
    ['topic' => 'Topological sort', 'difficulty' => 5,
        'stem' => 'Words are sorted by the rules of an unknown alphabet. Return its letters in a valid order, or an empty string if the input is contradictory.',
        'starter' => 'function alienOrder(words) {}',
        'approach' => 'Compare each pair of neighbouring words. Their first different letter gives one rule. Then sort the letters topologically.',
        'code' => <<<'JS'
function alienOrder(words) {
  const after = new Map();
  const waiting = new Map();
  for (const word of words) {
    for (const letter of word) {
      after.set(letter, new Set());
      waiting.set(letter, 0);
    }
  }
  for (let i = 1; i < words.length; i++) {
    const [first, second] = [words[i - 1], words[i]];
    let p = 0;
    while (p < first.length && p < second.length && first[p] === second[p]) p++;
    if (p === second.length && first.length > second.length) return '';
    if (p === first.length || p === second.length) continue;
    if (!after.get(first[p]).has(second[p])) {
      after.get(first[p]).add(second[p]);
      waiting.set(second[p], waiting.get(second[p]) + 1);
    }
  }
  const order = [...waiting.keys()].filter((letter) => waiting.get(letter) === 0);
  for (let i = 0; i < order.length; i++) {
    for (const letter of after.get(order[i])) {
      waiting.set(letter, waiting.get(letter) - 1);
      if (waiting.get(letter) === 0) order.push(letter);
    }
  }
  return order.length === waiting.size ? order.join('') : '';
}
JS,
        'explanation' => '**Time** O(total letters), **space** O(letters + rules). Three traps: `["abc", "ab"]` is invalid because a prefix must come first; the same rule found twice must be counted once; and letters without any rule still belong in the answer.'],
    ['topic' => 'Shortest paths', 'difficulty' => 5,
        'stem' => 'Given `edges` as `[from, to, cost]` with no negative costs, return the cheapest cost from `source` to every node (Infinity when unreachable). Nodes are 0 to n - 1.',
        'starter' => 'function cheapestCosts(n, edges, source) {}',
        'approach' => 'Dijkstra: always continue from the unfinished node with the lowest known cost. A min-heap finds it quickly. Ignore heap entries that are out of date.',
        'code' => <<<'JS'
class MinHeap {
  constructor() {
    this.items = [];
  }

  push(item) {
    const a = this.items;
    let i = a.push(item) - 1;
    while (i > 0 && a[i][0] < a[(i - 1) >> 1][0]) {
      const parent = (i - 1) >> 1;
      [a[i], a[parent]] = [a[parent], a[i]];
      i = parent;
    }
  }

  pop() {
    const a = this.items;
    const top = a[0];
    const last = a.pop();
    if (a.length > 0) {
      a[0] = last;
      let i = 0;
      while (true) {
        let smallest = i;
        for (const child of [2 * i + 1, 2 * i + 2]) {
          if (child < a.length && a[child][0] < a[smallest][0]) smallest = child;
        }
        if (smallest === i) break;
        [a[i], a[smallest]] = [a[smallest], a[i]];
        i = smallest;
      }
    }
    return top;
  }
}

function cheapestCosts(n, edges, source) {
  const graph = Array.from({ length: n }, () => []);
  for (const [from, to, cost] of edges) graph[from].push([to, cost]);
  const best = new Array(n).fill(Infinity);
  best[source] = 0;
  const heap = new MinHeap();
  heap.push([0, source]);
  while (heap.items.length > 0) {
    const [cost, node] = heap.pop();
    if (cost > best[node]) continue;
    for (const [next, extra] of graph[node]) {
      if (cost + extra < best[next]) {
        best[next] = cost + extra;
        heap.push([best[next], next]);
      }
    }
  }
  return best;
}
JS,
        'explanation' => '**Time** O((V + E) log V), **space** O(V + E). Know when to use what: BFS without weights, 0-1 BFS for costs 0 and 1, Dijkstra for costs that are not negative, Bellman-Ford in O(V × E) for negative costs, and Floyd-Warshall in O(V³) for all pairs.'],
    ['topic' => 'Shortest paths', 'difficulty' => 3,
        'stem' => 'Why can Dijkstra\'s algorithm give wrong answers when an edge has a negative cost?',
        'options' => [
            ['The heap cannot store negative numbers', false],
            ['It would always loop forever', false],
            ['It treats a node as finished when it takes it from the heap, but a later negative edge could still make it cheaper', true],
            ['It only works on trees', false]],
        'explanation' => 'The proof relies on costs never falling along a path. Adding a constant to all edges does not fix it, because that punishes paths with more edges. Use Bellman-Ford, which also detects negative cycles.'],
    ['topic' => 'Union-Find', 'difficulty' => 4,
        'stem' => 'Each account is `[name, email, email, …]`. Two accounts belong to one person if they share any email. Merge them, and return each as `[name, …emails in alphabetical order]`.',
        'starter' => 'function mergeAccounts(accounts) {}',
        'approach' => 'Give each account an index in a union-find. When an email was seen before, join the two accounts. Then collect the emails by group.',
        'code' => <<<'JS'
function mergeAccounts(accounts) {
  const parent = accounts.map((_, index) => index);
  const find = (x) => {
    while (parent[x] !== x) {
      parent[x] = parent[parent[x]];
      x = parent[x];
    }
    return x;
  };
  const owner = new Map();
  accounts.forEach(([, ...emails], index) => {
    for (const email of emails) {
      if (owner.has(email)) parent[find(index)] = find(owner.get(email));
      else owner.set(email, index);
    }
  });
  const groups = new Map();
  for (const [email, index] of owner) {
    const root = find(index);
    if (!groups.has(root)) groups.set(root, []);
    groups.get(root).push(email);
  }
  return [...groups].map(([root, emails]) => [accounts[root][0], ...emails.sort()]);
}
JS,
        'explanation' => '**Time** O(E log E) for sorting E emails, **space** O(E). Two people can share a name, so never join accounts by name. With path compression and union by size, each operation is almost O(1). Union-find beats DFS when connections keep arriving, but it cannot remove a connection.'],
    ['topic' => 'Minimum spanning tree', 'difficulty' => 3,
        'stem' => 'You connect 500 offices with cable at the lowest total cost, and the costs of all possible links are known. After building the minimum spanning tree, what is true about the route between two offices?',
        'options' => [
            ['It is always the cheapest possible route between them', false],
            ['It may cost more than another route, because the tree minimizes the total cost and not each route', true],
            ['It always uses the fewest links', false],
            ['There can be two routes between them', false]],
        'explanation' => 'Mixing up a spanning tree and shortest paths is a common mistake. Kruskal sorts the edges and joins groups with union-find, in O(E log E). Prim grows one tree with a heap and suits dense graphs.'],
    ['topic' => 'State-space search and 0-1 BFS', 'difficulty' => 5,
        'stem' => 'In a grid, 0 is open and 1 is a wall. You may break at most `k` walls. Return the fewest steps from the top left to the bottom right, or -1.',
        'starter' => 'function shortestWithBreaks(grid, k) {}',
        'approach' => 'The position alone is not enough: reaching a cell later but with more breaks left can be better. Run BFS on the state (row, column, breaks left), and visit a cell again only with more breaks left than before.',
        'code' => <<<'JS'
function shortestWithBreaks(grid, k) {
  const rows = grid.length;
  const columns = grid[0].length;
  const mostLeft = grid.map((row) => row.map(() => -1));
  const start = k - grid[0][0];
  if (start < 0) return -1;
  mostLeft[0][0] = start;
  let current = [[0, 0, start]];
  let steps = 0;
  while (current.length > 0) {
    const next = [];
    for (const [r, c, left] of current) {
      if (r === rows - 1 && c === columns - 1) return steps;
      for (const [nr, nc] of [[r + 1, c], [r - 1, c], [r, c + 1], [r, c - 1]]) {
        if (nr < 0 || nc < 0 || nr >= rows || nc >= columns) continue;
        const remaining = left - grid[nr][nc];
        if (remaining <= mostLeft[nr][nc]) continue;
        mostLeft[nr][nc] = remaining;
        next.push([nr, nc, remaining]);
      }
    }
    current = next;
    steps++;
  }
  return -1;
}
JS,
        'explanation' => '**Time** and **space** O(m × n × k). `remaining <= mostLeft` also rejects negative values, because `mostLeft` starts at -1. A different question, "break the fewest walls", ignores steps: use 0-1 BFS, where free moves go to the front of a deque and moves of cost 1 go to the back.'],
    ['topic' => 'Bridges and articulation points', 'difficulty' => 5,
        'stem' => 'Servers 0 to n - 1 are joined by two-way `connections`, with at most one between any two servers. Return the connections that would split the network if they failed.',
        'starter' => 'function criticalConnections(n, connections) {}',
        'approach' => 'Number the nodes in the order a DFS finds them. For each node, find the lowest number its subtree can reach without the edge it came from. If a child cannot get back to its parent or above, that edge is a bridge.',
        'code' => <<<'JS'
function criticalConnections(n, connections) {
  const graph = Array.from({ length: n }, () => []);
  for (const [a, b] of connections) {
    graph[a].push(b);
    graph[b].push(a);
  }
  const order = new Array(n).fill(-1);
  const low = new Array(n).fill(0);
  const bridges = [];
  let clock = 0;
  const visit = (node, parent) => {
    order[node] = low[node] = clock++;
    for (const next of graph[node]) {
      if (next === parent) continue;
      if (order[next] === -1) {
        visit(next, node);
        low[node] = Math.min(low[node], low[next]);
        if (low[next] > order[node]) bridges.push([node, next]);
      } else {
        low[node] = Math.min(low[node], order[next]);
      }
    }
  };
  for (let node = 0; node < n; node++) if (order[node] === -1) visit(node, -1);
  return bridges;
}
JS,
        'explanation' => '**Time** O(V + E), **space** O(V + E). Removing each edge and checking the network again costs O(E × (V + E)). For critical **servers** (articulation points), use `low[next] >= order[node]`, and treat the DFS root separately: it is critical when it has two or more DFS children.'],
    ['topic' => 'DP fundamentals', 'difficulty' => 3,
        'stem' => 'Which problem should **not** be solved with dynamic programming?',
        'options' => [
            ['Fewest coins that make an amount', false],
            ['Longest common subsequence of two strings', false],
            ['Number of ways to climb n stairs with steps of 1 or 2', false],
            ['Listing every subset of a set', true]],
        'explanation' => 'DP needs subproblems that repeat and an answer built from their answers. Listing all subsets must produce 2ⁿ results, so nothing can be reused: use backtracking. When a question says "count", "minimum" or "is it possible", think of DP; when it says "list all", think of backtracking.'],
    ['topic' => '1D DP', 'difficulty' => 4,
        'stem' => 'Return the fewest coins that make `amount`, or -1 if it is impossible. You have unlimited coins of each value.',
        'starter' => 'function fewestCoins(coins, amount) {}',
        'approach' => 'Let `best[a]` be the fewest coins for amount a. The last coin is one of the given coins, so `best[a] = 1 + min(best[a - coin])`.',
        'code' => <<<'JS'
function fewestCoins(coins, amount) {
  const best = new Array(amount + 1).fill(Infinity);
  best[0] = 0;
  for (let a = 1; a <= amount; a++) {
    for (const coin of coins) {
      if (coin <= a) best[a] = Math.min(best[a], best[a - coin] + 1);
    }
  }
  return best[amount] === Infinity ? -1 : best[amount];
}
JS,
        'explanation' => '**Time** O(amount × coins), **space** O(amount). Greedy fails: for coins 1, 3, 4 and amount 6 it picks 4 + 1 + 1, but 3 + 3 is better. **Follow-up:** to count combinations, put the coin loop outside; with the amount loop outside, you count different orders separately.'],
    ['topic' => '1D DP', 'difficulty' => 4,
        'stem' => 'Can `s` be split into words from `dictionary`? Words can be used more than once.',
        'starter' => 'function canSplit(s, dictionary) {}',
        'approach' => 'Let `ok[end]` say whether the first `end` letters can be split. It is true when some `ok[start]` is true and the letters between them form a word.',
        'code' => <<<'JS'
function canSplit(s, dictionary) {
  const words = new Set(dictionary);
  const longest = Math.max(0, ...dictionary.map((word) => word.length));
  const ok = new Array(s.length + 1).fill(false);
  ok[0] = true;
  for (let end = 1; end <= s.length; end++) {
    for (let start = Math.max(0, end - longest); start < end; start++) {
      if (ok[start] && words.has(s.slice(start, end))) {
        ok[end] = true;
        break;
      }
    }
  }
  return ok[s.length];
}
JS,
        'explanation' => '**Time** O(n × L²) for words up to length L, **space** O(n). Plain recursion without memory is exponential on input such as `"aaaa…b"`. **Follow-up:** returning every possible sentence uses recursion with memory, and the result itself can be exponential.'],
    ['topic' => '2D DP', 'difficulty' => 4,
        'stem' => 'Return the area of the largest square that contains only 1s in a grid of 0s and 1s.',
        'starter' => 'function largestSquare(grid) {}',
        'approach' => 'Let `side[c]` be the side of the largest square ending at the current cell. For a 1, it is one more than the smallest of the squares above, to the left and diagonally above-left.',
        'code' => <<<'JS'
function largestSquare(grid) {
  const columns = grid[0]?.length ?? 0;
  const side = new Array(columns + 1).fill(0);
  let best = 0;
  for (const row of grid) {
    let diagonal = 0;
    for (let c = 1; c <= columns; c++) {
      const above = side[c];
      side[c] = row[c - 1] === 1 ? 1 + Math.min(above, side[c - 1], diagonal) : 0;
      best = Math.max(best, side[c]);
      diagonal = above;
    }
  }
  return best * best;
}
JS,
        'explanation' => '**Time** O(m × n), **space** O(n) with one row. Write the 2D table first and compress it only when asked. The minimum is right because a square of side s needs three overlapping squares of side s - 1. Summing `side` instead counts all squares.'],
    ['topic' => 'Knapsack patterns', 'difficulty' => 4,
        'stem' => 'Can `nums` (positive integers) be split into two groups with equal sums?',
        'starter' => 'function canPartition(nums) {}',
        'approach' => 'An odd total is impossible. Otherwise ask whether some of the numbers add up to half: a 0/1 knapsack.',
        'code' => <<<'JS'
function canPartition(nums) {
  const total = nums.reduce((a, b) => a + b, 0);
  if (total % 2 === 1) return false;
  const half = total / 2;
  const reachable = new Array(half + 1).fill(false);
  reachable[0] = true;
  for (const value of nums) {
    for (let sum = half; sum >= value; sum--) {
      if (reachable[sum - value]) reachable[sum] = true;
    }
  }
  return reachable[half];
}
JS,
        'explanation' => '**Time** O(n × total), **space** O(total). The inner loop runs **downward** so each number is used once. Running it upward allows reuse, which is the unlimited knapsack. "Target sum with plus and minus signs" and "last stone weight" reduce to the same question.'],
    ['topic' => 'DP on strings and subsequences', 'difficulty' => 4,
        'stem' => 'Return the longest subsequence that `a` and `b` have in common (the string itself, not only its length).',
        'starter' => 'function longestCommon(a, b) {}',
        'approach' => 'Fill a table of lengths for all suffixes. When the letters match, take 1 plus the diagonal; otherwise, take the better neighbour. Then walk the table from the start to read the answer.',
        'code' => <<<'JS'
function longestCommon(a, b) {
  const length = Array.from({ length: a.length + 1 }, () => new Array(b.length + 1).fill(0));
  for (let i = a.length - 1; i >= 0; i--) {
    for (let j = b.length - 1; j >= 0; j--) {
      length[i][j] = a[i] === b[j]
        ? 1 + length[i + 1][j + 1]
        : Math.max(length[i + 1][j], length[i][j + 1]);
    }
  }
  let result = '';
  let i = 0;
  let j = 0;
  while (i < a.length && j < b.length) {
    if (a[i] === b[j]) {
      result += a[i];
      i++;
      j++;
    } else if (length[i + 1][j] >= length[i][j + 1]) i++;
    else j++;
  }
  return result;
}
JS,
        'explanation' => '**Time** and **space** O(m × n). Two rows are enough for the length, but the full table is needed to rebuild the string. `git diff` is based on this problem. The longest palindromic subsequence is the longest common subsequence of a string and its reverse.'],
    ['topic' => 'Longest increasing subsequence', 'difficulty' => 5,
        'stem' => 'Return the length of the longest strictly increasing subsequence in O(n log n).',
        'starter' => 'function longestIncreasing(nums) {}',
        'approach' => 'Let `tails[i]` be the smallest possible last value of an increasing subsequence of length i + 1. This list is always sorted, so binary search finds the place each number improves.',
        'code' => <<<'JS'
function longestIncreasing(nums) {
  const tails = [];
  for (const value of nums) {
    let low = 0;
    let high = tails.length;
    while (low < high) {
      const mid = (low + high) >> 1;
      if (tails[mid] < value) low = mid + 1;
      else high = mid;
    }
    tails[low] = value;
  }
  return tails.length;
}
JS,
        'explanation' => '**Time** O(n log n), **space** O(n). `tails` is **not** the subsequence itself, only its length is right; keep parent links to rebuild it. Explain the O(n²) version first. **Follow-up:** for nested envelopes, sort by width ascending and height **descending**, then use this on the heights.'],
    ['topic' => 'Edit distance', 'difficulty' => 5,
        'stem' => 'Return the fewest single-letter inserts, deletes or replacements that turn `a` into `b`.',
        'starter' => 'function editDistance(a, b) {}',
        'approach' => 'Let `row[j]` be the cost for the letters of `a` so far and the first j letters of `b`. Equal letters cost nothing extra. Otherwise add 1 to the best of replace, delete and insert.',
        'code' => <<<'JS'
function editDistance(a, b) {
  let row = Array.from({ length: b.length + 1 }, (_, j) => j);
  for (let i = 1; i <= a.length; i++) {
    const next = [i];
    for (let j = 1; j <= b.length; j++) {
      next[j] = a[i - 1] === b[j - 1]
        ? row[j - 1]
        : 1 + Math.min(row[j - 1], row[j], next[j - 1]);
    }
    row = next;
  }
  return row[b.length];
}
JS,
        'explanation' => '**Time** O(m × n), **space** O(n). Be ready to say what each neighbour means: diagonal is replace, above is delete, and left is insert. The first row and column are the cost of inserting or deleting everything. It is used in spell checkers and DNA comparison.'],
    ['topic' => 'State machine DP', 'difficulty' => 4,
        'stem' => 'You see daily stock prices and may trade as often as you like, holding one share at most. After selling, you must wait one day before buying again. Return the highest profit.',
        'starter' => 'function maxProfitWithCooldown(prices) {}',
        'approach' => 'On any day you are in one of three states: holding a share, just sold, or free to buy. Write how each state is reached from the day before.',
        'code' => <<<'JS'
function maxProfitWithCooldown(prices) {
  let holding = -Infinity;
  let sold = 0;
  let free = 0;
  for (const price of prices) {
    const previousSold = sold;
    sold = holding + price;
    holding = Math.max(holding, free - price);
    free = Math.max(free, previousSold);
  }
  return Math.max(sold, free);
}
JS,
        'explanation' => '**Time** O(n), **space** O(1). Drawing the three states and their arrows first makes the code easy. For an empty list the result is 0. A trading fee changes only `sold = holding + price - fee`. A limit of k trades adds a dimension for the number of trades used.'],
    ['topic' => 'Interval DP', 'difficulty' => 5,
        'stem' => 'Bursting balloon i earns `left × nums[i] × right`, using its current neighbours (1 beyond the edges). Return the most you can earn by bursting all balloons.',
        'starter' => 'function maxCoins(nums) {}',
        'approach' => 'Choosing the first balloon to burst mixes the two sides. Choose the **last** one in a range instead: its neighbours are then the fixed edges of the range, and both sides are independent.',
        'code' => <<<'JS'
function maxCoins(nums) {
  const a = [1, ...nums, 1];
  const best = a.map(() => new Array(a.length).fill(0));
  for (let width = 2; width < a.length; width++) {
    for (let left = 0; left + width < a.length; left++) {
      const right = left + width;
      for (let last = left + 1; last < right; last++) {
        const coins = best[left][last] + a[left] * a[last] * a[right] + best[last][right];
        best[left][right] = Math.max(best[left][right], coins);
      }
    }
  }
  return best[0][a.length - 1];
}
JS,
        'explanation' => '**Time** O(n³), **space** O(n²). Loop by width, so shorter ranges are ready before longer ones. The same plan solves matrix chain multiplication, cutting a stick and splitting a polygon into triangles.'],
    ['topic' => 'DP on trees', 'difficulty' => 4,
        'stem' => 'Each node of a binary tree holds money. You cannot take money from a node and its direct parent. Return the most you can take. Nodes are `{ value, left, right }`.',
        'starter' => 'function maxFromTree(root) {}',
        'approach' => 'Return two numbers from every subtree: the best when its root is taken, and the best when it is not. The parent combines them.',
        'code' => <<<'JS'
function maxFromTree(root) {
  const visit = (node) => {
    if (!node) return [0, 0];
    const [leftTaken, leftSkipped] = visit(node.left);
    const [rightTaken, rightSkipped] = visit(node.right);
    return [
      node.value + leftSkipped + rightSkipped,
      Math.max(leftTaken, leftSkipped) + Math.max(rightTaken, rightSkipped),
    ];
  };
  return Math.max(...visit(root));
}
JS,
        'explanation' => '**Time** O(n), **space** O(h). Recursion that looks at the grandchildren without memory visits nodes again and again and is exponential. A skipped node may have skipped children too, so use the maximum there. "Fewest cameras to watch a tree" uses three states in the same way.'],
    ['topic' => 'Bitmask DP', 'difficulty' => 5,
        'stem' => '`cost[i][j]` is the cost of giving task j to person i. There are n people and n tasks, with n up to about 16. Return the lowest total cost when each person gets one task.',
        'starter' => 'function assignTasks(cost) {}',
        'approach' => 'Store the set of given tasks as bits in an integer. The number of set bits is the next person, so the mask alone describes the state.',
        'code' => <<<'JS'
function assignTasks(cost) {
  const n = cost.length;
  const best = new Array(1 << n).fill(Infinity);
  best[0] = 0;
  for (let mask = 0; mask < (1 << n) - 1; mask++) {
    let person = 0;
    for (let bits = mask; bits > 0; bits &= bits - 1) person++;
    for (let task = 0; task < n; task++) {
      if (mask & (1 << task)) continue;
      const next = mask | (1 << task);
      best[next] = Math.min(best[next], best[mask] + cost[person][task]);
    }
  }
  return best[(1 << n) - 1];
}
JS,
        'explanation' => '**Time** O(n × 2ⁿ), **space** O(2ⁿ), against n! for trying all orders. A limit such as n ≤ 20 in the question is the hint for this pattern. For the travelling salesman, add the last city to the state, for O(n² × 2ⁿ). The Hungarian algorithm solves large assignments in O(n³).'],
    ['topic' => 'Greedy algorithms', 'difficulty' => 4,
        'stem' => 'From index i you can jump up to `nums[i]` places forward. Return the fewest jumps from the first to the last index. The end is always reachable.',
        'starter' => 'function fewestJumps(nums) {}',
        'approach' => 'Think of BFS levels. All positions reachable with the current number of jumps form a range. When you reach its end, one more jump takes you as far as anything in that range can go.',
        'code' => <<<'JS'
function fewestJumps(nums) {
  let jumps = 0;
  let rangeEnd = 0;
  let farthest = 0;
  for (let i = 0; i < nums.length - 1; i++) {
    farthest = Math.max(farthest, i + nums[i]);
    if (i === rangeEnd) {
      jumps++;
      rangeEnd = farthest;
    }
  }
  return jumps;
}
JS,
        'explanation' => '**Time** O(n), **space** O(1), against O(n²) for DP. Stop before the last index, or you count one jump too many. For any greedy answer, be ready to argue why the local choice is safe: here, a later start inside the range never needs fewer jumps to reach it.'],
    ['topic' => 'Greedy algorithms', 'difficulty' => 4,
        'stem' => 'On a circular route, station i has `gas[i]` fuel, and driving to the next station costs `cost[i]`. Return the station from which you can complete the circle, or -1. If there is an answer, it is unique.',
        'starter' => 'function startStation(gas, cost) {}',
        'approach' => 'If the total fuel is less than the total cost, there is no answer. Otherwise, when the tank goes below zero at station i, no station from the current start to i can work, so start again at i + 1.',
        'code' => <<<'JS'
function startStation(gas, cost) {
  let total = 0;
  let tank = 0;
  let start = 0;
  for (let i = 0; i < gas.length; i++) {
    const change = gas[i] - cost[i];
    total += change;
    tank += change;
    if (tank < 0) {
      start = i + 1;
      tank = 0;
    }
  }
  return total >= 0 ? start : -1;
}
JS,
        'explanation' => '**Time** O(n), **space** O(1). **Why skipping is safe:** you arrived at every station in between with at least 0 fuel. Starting there with an empty tank can only be worse, so you would run out at the same place.'],
    ['topic' => 'Bit manipulation', 'difficulty' => 5,
        'stem' => 'Every number in `nums` appears three times, except one that appears once. Return it, using O(1) extra space. Numbers are 32-bit and can be negative.',
        'starter' => 'function singleNumber(nums) {}',
        'approach' => 'Count how many numbers have each bit set. Bits from the triples add up to multiples of three, so the remainder is the bit of the single number.',
        'code' => <<<'JS'
function singleNumber(nums) {
  let result = 0;
  for (let bit = 0; bit < 32; bit++) {
    let count = 0;
    for (const value of nums) count += (value >>> bit) & 1;
    if (count % 3 !== 0) result |= 1 << bit;
  }
  return result;
}
JS,
        'explanation' => '**Time** O(32 × n), **space** O(1). When all others appear **twice**, a plain XOR is enough. JavaScript bit operators work on signed 32-bit numbers, so negative results come out right. **Follow-up:** with two single numbers, XOR everything, then split the numbers by any bit that is set in the result.'],
    ['topic' => 'Interval scheduling', 'difficulty' => 4,
        'stem' => 'Given meetings as `[start, end]`, return the fewest rooms needed. A meeting that starts exactly when another ends can use its room.',
        'starter' => 'function meetingRooms(meetings) {}',
        'approach' => 'Sort the starts and the ends separately. Go through the starts: if the earliest unfinished meeting has ended, reuse its room, otherwise add one.',
        'code' => <<<'JS'
function meetingRooms(meetings) {
  const starts = meetings.map(([start]) => start).sort((a, b) => a - b);
  const ends = meetings.map(([, end]) => end).sort((a, b) => a - b);
  let rooms = 0;
  let finished = 0;
  for (const start of starts) {
    if (start >= ends[finished]) finished++;
    else rooms++;
  }
  return rooms;
}
JS,
        'explanation' => '**Time** O(n log n), **space** O(n). It does not matter **which** meeting ended, only how many are running. A min-heap of end times gives the same result and also tells you the room.'],
    ['topic' => 'Interval scheduling', 'difficulty' => 3,
        'stem' => 'You want to attend as many meetings as possible, and they may not overlap. Which greedy rule is always optimal?',
        'options' => [
            ['Always pick the meeting that starts first', false],
            ['Always pick the shortest meeting', false],
            ['Always pick the meeting that ends first', true],
            ['Always pick the meeting with the fewest conflicts', false]],
        'explanation' => 'Ending first leaves the most time for the rest: in any best plan, the first meeting can be swapped for the one that ends first. Each other rule has a counterexample. If meetings have different **values**, greedy fails, and you need DP with binary search, in O(n log n).'],
    ['topic' => 'Problem-solving framework', 'difficulty' => 4,
        'stem' => 'You are 10 minutes into a 45-minute coding round and only have a brute-force idea. What do you do and say?',
        'expected' => <<<'MD'
1. **Say the brute force aloud**, with its complexity: "This is O(n²). I will look for something faster before I code."
2. **Find the repeated work.** What is calculated again and again? That points to a hash map, prefix sums, sorting or DP.
3. **Use the limits.** n ≤ 20 suggests bitmasks or backtracking, n ≤ 10⁴ allows O(n²), n ≤ 10⁵ needs O(n log n), and a sorted input suggests binary search or two pointers.
4. **Try a small example by hand** and watch what you do yourself.
5. **Set a limit.** With about 25 minutes left, code the best idea you have. Working brute force beats an unfinished clever answer.
6. **Test aloud** with a normal case, an empty input, one element and duplicates. Then state the final complexity.
MD,
        'explanation' => 'Interviewers score communication, problem solving, code and testing separately. Silence costs points in all of them. If you get a hint, use it and say how it helps: ignoring hints is a common reason for rejection.'],
];
