<?php

// List nodes are { value, next } and tree nodes are { value, left, right }.
return [
    ['topic' => 'Reversal', 'difficulty' => 5,
        'stem' => 'Reverse a linked list in groups of `k` nodes. Leave a last group with fewer than `k` nodes as it is. Nodes are `{ value, next }`. Use O(1) extra space.',
        'starter' => 'function reverseInGroups(head, k) {}',
        'approach' => 'Put a dummy node in front. For each group, check that k nodes exist, reverse the links inside the group, and connect both ends.',
        'code' => <<<'JS'
function reverseInGroups(head, k) {
  const dummy = { value: 0, next: head };
  let before = dummy;
  while (true) {
    let end = before;
    for (let i = 0; i < k && end; i++) end = end.next;
    if (!end) return dummy.next;
    const start = before.next;
    let previous = end.next;
    let node = start;
    for (let i = 0; i < k; i++) {
      const next = node.next;
      node.next = previous;
      previous = node;
      node = next;
    }
    before.next = end;
    before = start;
  }
}
JS,
        'explanation' => '**Time** O(n), **space** O(1); a recursive version uses O(n / k) stack. Starting `previous` at the node after the group connects the reversed tail automatically. After reversing, `start` is the end of its group.'],
    ['topic' => 'Fast and slow pointers', 'difficulty' => 4,
        'stem' => 'A linked list may contain a cycle. Return the node where the cycle **begins**, or null. Use O(1) space, and explain why it works.',
        'starter' => 'function cycleStart(head) {}',
        'approach' => 'Move one pointer by one and another by two until they meet. Then start a pointer at the head and move both by one: they meet where the cycle begins.',
        'code' => <<<'JS'
function cycleStart(head) {
  let slow = head;
  let fast = head;
  while (fast && fast.next) {
    slow = slow.next;
    fast = fast.next.next;
    if (slow === fast) {
      let node = head;
      while (node !== slow) {
        node = node.next;
        slow = slow.next;
      }
      return node;
    }
  }
  return null;
}
JS,
        'explanation' => '**Why:** let the cycle start `a` steps from the head, and the pointers meet `b` steps into it. The fast pointer moved twice as far, so `2(a + b) = a + b + m × cycle length`, and `a + b` is a multiple of the cycle length. Walking `a` more steps from the meeting point ends at the cycle start. **Time** O(n), **space** O(1). The same idea finds a duplicate in an array of n + 1 values from 1 to n.'],
    ['topic' => 'Merging and reordering', 'difficulty' => 4,
        'stem' => 'Reorder a linked list from `1→2→3→4→5` to `1→5→2→4→3` in place, without changing any values. Nodes are `{ value, next }`.',
        'starter' => 'function reorderList(head) {}',
        'approach' => 'Combine three basic steps: find the middle, reverse the second half, and merge the halves by taking turns.',
        'code' => <<<'JS'
function reorderList(head) {
  if (!head) return head;
  let slow = head;
  let fast = head;
  while (fast.next && fast.next.next) {
    slow = slow.next;
    fast = fast.next.next;
  }
  let node = slow.next;
  slow.next = null;
  let second = null;
  while (node) {
    const next = node.next;
    node.next = second;
    second = node;
    node = next;
  }
  let first = head;
  while (second) {
    const nextFirst = first.next;
    const nextSecond = second.next;
    first.next = second;
    second.next = nextFirst;
    first = nextFirst;
    second = nextSecond;
  }
  return head;
}
JS,
        'explanation' => '**Time** O(n), **space** O(1). Forgetting `slow.next = null` leaves a cycle, which is the most common bug here. The first two steps also answer "is this list a palindrome?".'],
    ['topic' => 'LRU cache', 'difficulty' => 5,
        'stem' => 'Design a cache with a fixed capacity and O(1) `get(key)` and `put(key, value)`. When it is full, remove the least recently used key. `get` returns -1 for a missing key. Do not rely on the ordering of a built-in map.',
        'starter' => "class LRUCache {\n  constructor(capacity) {}\n  get(key) {}\n  put(key, value) {}\n}",
        'approach' => 'A hash map finds a node in O(1). A doubly linked list keeps the order of use, so moving or removing a known node is O(1) too. Fake first and last nodes remove the special cases.',
        'code' => <<<'JS'
class LRUCache {
  constructor(capacity) {
    this.capacity = capacity;
    this.nodes = new Map();
    this.head = {};
    this.tail = {};
    this.head.next = this.tail;
    this.tail.prev = this.head;
  }

  unlink(node) {
    node.prev.next = node.next;
    node.next.prev = node.prev;
  }

  addToFront(node) {
    node.prev = this.head;
    node.next = this.head.next;
    this.head.next.prev = node;
    this.head.next = node;
  }

  get(key) {
    const node = this.nodes.get(key);
    if (!node) return -1;
    this.unlink(node);
    this.addToFront(node);
    return node.value;
  }

  put(key, value) {
    if (this.capacity <= 0) return;
    const existing = this.nodes.get(key);
    if (existing) {
      existing.value = value;
      this.unlink(existing);
      this.addToFront(existing);
      return;
    }
    if (this.nodes.size === this.capacity) {
      const oldest = this.tail.prev;
      this.unlink(oldest);
      this.nodes.delete(oldest.key);
    }
    const node = { key, value };
    this.nodes.set(key, node);
    this.addToFront(node);
  }
}
JS,
        'explanation' => '**Time** O(1) for both, **space** O(capacity). Each node stores its key, because removing the oldest node must also delete the map entry. **Follow-ups:** a JavaScript `Map` keeps insertion order, so delete-and-set is a short version; for many threads, use a lock per shard; Redis samples keys and approximates LRU to save memory.'],
    ['topic' => 'Copy a list with random pointers', 'difficulty' => 4,
        'stem' => 'Each node is `{ value, next, random }`, where `random` points to any node or null. Return a deep copy, using O(1) space besides the copy.',
        'starter' => 'function copyRandomList(head) {}',
        'approach' => 'Insert each copy right after its original. The copy of `node.random` is then `node.random.next`. Finally, separate the two lists.',
        'code' => <<<'JS'
function copyRandomList(head) {
  for (let node = head; node; node = node.next.next) {
    node.next = { value: node.value, next: node.next, random: null };
  }
  for (let node = head; node; node = node.next.next) {
    node.next.random = node.random ? node.random.next : null;
  }
  const copyHead = head ? head.next : null;
  for (let node = head; node; node = node.next) {
    const copy = node.next;
    node.next = copy.next;
    copy.next = copy.next ? copy.next.next : null;
  }
  return copyHead;
}
JS,
        'explanation' => '**Time** O(n), **space** O(1). Offer the simpler version first: a `Map` from original to copy, with O(n) space. It also works for cloning a graph. The method above changes the original for a moment, so it is unsafe if other threads read the list.'],
    ['topic' => 'Expression evaluation', 'difficulty' => 5,
        'stem' => 'Evaluate a string such as `"2*(5+5*2)/3 - -4"` without `eval`. Support `+ - * /`, parentheses, spaces and a minus sign before a number or bracket. Division drops the fraction.',
        'starter' => 'function calculate(expression) {}',
        'approach' => 'Write one small function per precedence level: an expression adds terms, a term multiplies factors, and a factor is a number, a minus followed by a factor, or an expression in brackets.',
        'code' => <<<'JS'
function calculate(expression) {
  const tokens = expression.match(/\d+|[-+*/()]/g) ?? [];
  let position = 0;

  const factor = () => {
    const token = tokens[position++];
    if (token === '-') return -factor();
    if (token === '(') {
      const value = sum();
      position++; // the closing bracket
      return value;
    }
    return Number(token);
  };

  const product = () => {
    let value = factor();
    while (tokens[position] === '*' || tokens[position] === '/') {
      const operator = tokens[position++];
      const right = factor();
      value = operator === '*' ? value * right : Math.trunc(value / right);
    }
    return value;
  };

  const sum = () => {
    let value = product();
    while (tokens[position] === '+' || tokens[position] === '-') {
      const operator = tokens[position++];
      const right = product();
      value = operator === '+' ? value + right : value - right;
    }
    return value;
  };

  return sum();
}
JS,
        'explanation' => '**Time** O(n), **space** O(n). Loops inside each level make `8 - 3 - 2` equal 3 and not 7. Use `Math.trunc`: `Math.floor` rounds -7 / 2 to -4 instead of -3. The other common answer uses two stacks, one for numbers and one for operators.'],
    ['topic' => 'Stack problems', 'difficulty' => 3,
        'stem' => 'A stack must return its minimum in O(1). Someone keeps a single `min` variable instead of a second stack. Which operation breaks it?',
        'options' => [
            ['`push`, because comparing takes O(n)', false],
            ['`pop`, because removing the minimum does not tell you the previous minimum', true],
            ['`top`, because the top is not always the minimum', false],
            ['None: a single variable is enough', false]],
        'explanation' => 'Store the minimum at the time of each push, in a second stack or beside each value. An O(1) extra space version stores the difference to the current minimum, but be careful with number overflow.'],
    ['topic' => 'Monotonic stack', 'difficulty' => 5,
        'stem' => 'Bars of width 1 have the given heights. Return the area of the largest rectangle that fits inside the histogram.',
        'starter' => 'function largestRectangle(heights) {}',
        'approach' => 'Keep a stack of bar indexes with rising heights. When a lower bar arrives, each taller bar on the stack can go no further right: remove it and compute its area. Its left limit is the new top of the stack.',
        'code' => <<<'JS'
function largestRectangle(heights) {
  const stack = [];
  let best = 0;
  for (let i = 0; i <= heights.length; i++) {
    const current = i === heights.length ? 0 : heights[i];
    while (stack.length > 0 && heights[stack[stack.length - 1]] >= current) {
      const height = heights[stack.pop()];
      const left = stack.length > 0 ? stack[stack.length - 1] : -1;
      best = Math.max(best, height * (i - left - 1));
    }
    stack.push(i);
  }
  return best;
}
JS,
        'explanation' => '**Time** O(n): each bar is added and removed once. **Space** O(n). The extra step with height 0 empties the stack at the end. **Follow-up:** for the largest rectangle of 1s in a matrix, build a histogram for each row and use this function.'],
    ['topic' => 'Queues and deques', 'difficulty' => 5,
        'stem' => 'Return the maximum of every window of size `k` as it slides over `nums`, in O(n).',
        'starter' => 'function windowMaximums(nums, k) {}',
        'approach' => 'Keep indexes in a queue with falling values. A new value removes smaller ones from the back, because they can never be a maximum again. The front is always the maximum.',
        'code' => <<<'JS'
function windowMaximums(nums, k) {
  const queue = [];
  let front = 0;
  const result = [];
  for (let i = 0; i < nums.length; i++) {
    while (queue.length > front && nums[queue[queue.length - 1]] <= nums[i]) queue.pop();
    queue.push(i);
    if (queue[front] <= i - k) front++;
    if (i >= k - 1) result.push(nums[queue[front]]);
  }
  return result;
}
JS,
        'explanation' => '**Time** O(n), **space** O(n) here, or O(k) with a real deque. The code uses a `front` index because `Array.shift()` can be O(n) in JavaScript. Store indexes and not values, so you know when an item leaves the window.'],
    ['topic' => 'Search in rotated sorted array', 'difficulty' => 4,
        'stem' => 'A sorted array of different numbers was rotated at an unknown point. Return the index of `target`, or -1, in O(log n).',
        'starter' => 'function searchRotated(nums, target) {}',
        'approach' => 'At least one half of any range is sorted. Find out which half, check whether the target is inside its limits, and drop the other half.',
        'code' => <<<'JS'
function searchRotated(nums, target) {
  let low = 0;
  let high = nums.length - 1;
  while (low <= high) {
    const mid = low + Math.floor((high - low) / 2);
    if (nums[mid] === target) return mid;
    if (nums[low] <= nums[mid]) {
      if (nums[low] <= target && target < nums[mid]) high = mid - 1;
      else low = mid + 1;
    } else if (nums[mid] < target && target <= nums[high]) low = mid + 1;
    else high = mid - 1;
  }
  return -1;
}
JS,
        'explanation' => '**Time** O(log n), **space** O(1). `nums[low] <= nums[mid]` needs the equals sign for ranges of two items. **Follow-up:** with duplicates, `nums[low] === nums[mid] === nums[high]` tells you nothing, so you can only shrink by one, and the worst case is O(n).'],
    ['topic' => 'Binary search', 'difficulty' => 3,
        'stem' => 'This function should return the first index with `nums[i] >= target`. What is wrong?',
        'starter' => <<<'JS'
function lowerBound(nums, target) {
  let low = 0;
  let high = nums.length - 1;
  while (low < high) {
    const mid = Math.floor((low + high) / 2);
    if (nums[mid] < target) low = mid + 1;
    else high = mid;
  }
  return low;
}
JS,
        'options' => [
            ['It loops forever when `low` and `high` are neighbours', false],
            ['`low = mid + 1` can skip the answer', false],
            ['When every value is smaller than the target it returns the last index instead of `nums.length`', true],
            ['Nothing: it is correct', false]],
        'explanation' => 'The answer can be `nums.length`, so `high` must start there. In binary search, first decide what range the answer can be in, then keep that range true on every step. In languages with fixed-size integers, use `low + (high - low) / 2` to avoid overflow.'],
    ['topic' => 'Binary search on the answer', 'difficulty' => 5,
        'stem' => 'Split `nums` (no negative numbers) into `k` contiguous parts so that the largest part sum is as small as possible. Return that sum.',
        'starter' => 'function splitArray(nums, k) {}',
        'approach' => 'Guess the limit. A greedy pass counts how many parts it needs. A higher limit never needs more parts, so binary search finds the smallest limit that works.',
        'code' => <<<'JS'
function splitArray(nums, k) {
  const partsNeeded = (limit) => {
    let parts = 1;
    let sum = 0;
    for (const value of nums) {
      if (sum + value > limit) {
        parts++;
        sum = 0;
      }
      sum += value;
    }
    return parts;
  };
  let low = Math.max(...nums);
  let high = nums.reduce((a, b) => a + b, 0);
  while (low < high) {
    const mid = Math.floor((low + high) / 2);
    if (partsNeeded(mid) <= k) high = mid;
    else low = mid + 1;
  }
  return low;
}
JS,
        'explanation' => '**Time** O(n log S), where S is the total, **space** O(1). `low` starts at the largest value, because that value has to fit in some part. The hint for this pattern is "make the maximum as small as possible". Ship capacity, eating speed and placing routers all use it.'],
    ['topic' => 'Quickselect', 'difficulty' => 4,
        'stem' => 'Return the k-th largest value of an unsorted array without sorting all of it.',
        'starter' => 'function kthLargest(nums, k) {}',
        'approach' => 'Partition around a random pivot, as in quicksort, but continue only in the part that contains the target index. Use three groups so equal values are handled together.',
        'code' => <<<'JS'
function kthLargest(nums, k) {
  const a = [...nums];
  const target = a.length - k;
  let low = 0;
  let high = a.length - 1;
  while (true) {
    const pivot = a[low + Math.floor(Math.random() * (high - low + 1))];
    let less = low;
    let i = low;
    let more = high;
    while (i <= more) {
      if (a[i] < pivot) {
        [a[i], a[less]] = [a[less], a[i]];
        i++;
        less++;
      } else if (a[i] > pivot) {
        [a[i], a[more]] = [a[more], a[i]];
        more--;
      } else i++;
    }
    if (target < less) high = less - 1;
    else if (target > more) low = more + 1;
    else return pivot;
  }
}
JS,
        'explanation' => '**Time** O(n) on average, because the work halves: n + n/2 + n/4 + …. The worst case is O(n²), which a random pivot makes unlikely. A min-heap of size k takes O(n log k) and is better for a stream.'],
    ['topic' => 'Median of two sorted arrays', 'difficulty' => 5,
        'stem' => 'Return the median of two sorted arrays in O(log(min(m, n))). At least one array is not empty.',
        'starter' => 'function medianOfTwo(a, b) {}',
        'approach' => 'Cut both arrays so that the left sides hold half of all values. The cut is right when each left maximum is at most the other right minimum. Binary search the cut in the shorter array.',
        'code' => <<<'JS'
function medianOfTwo(a, b) {
  if (a.length > b.length) return medianOfTwo(b, a);
  const half = Math.floor((a.length + b.length + 1) / 2);
  let low = 0;
  let high = a.length;
  while (true) {
    const i = Math.floor((low + high) / 2);
    const j = half - i;
    const leftA = i > 0 ? a[i - 1] : -Infinity;
    const rightA = i < a.length ? a[i] : Infinity;
    const leftB = j > 0 ? b[j - 1] : -Infinity;
    const rightB = j < b.length ? b[j] : Infinity;
    if (leftA > rightB) high = i - 1;
    else if (leftB > rightA) low = i + 1;
    else {
      const left = Math.max(leftA, leftB);
      if ((a.length + b.length) % 2 === 1) return left;
      return (left + Math.min(rightA, rightB)) / 2;
    }
  }
}
JS,
        'explanation' => '**Time** O(log(min(m, n))), **space** O(1). Searching the shorter array keeps `j` inside its limits. The infinities handle cuts at either end. Mention the O(m + n) merge first, then improve it.'],
    ['topic' => 'Sorting algorithms', 'difficulty' => 3,
        'stem' => 'You must sort 50 GB of log lines on a machine with 4 GB of memory. Which approach fits?',
        'options' => [
            ['Quicksort in memory, because it sorts in place', false],
            ['Counting sort on the lines', false],
            ['Heap sort, because it needs O(1) extra space', false],
            ['Sort chunks that fit in memory, write them to disk, then merge them with a min-heap', true]],
        'explanation' => 'This is external merge sort. Merging k sorted files with a heap costs O(n log k) and reads each file in order, which suits disks. In-place algorithms still need all the data in memory.'],
    ['topic' => 'Subsets and permutations', 'difficulty' => 4,
        'stem' => 'Return all unique permutations of `nums`, which may contain duplicates.',
        'starter' => 'function uniquePermutations(nums) {}',
        'approach' => 'Sort so that equal values are neighbours. Skip a value when its equal left neighbour is not used in the current permutation. This forces equal values into one fixed order.',
        'code' => <<<'JS'
function uniquePermutations(nums) {
  const a = [...nums].sort((x, y) => x - y);
  const used = new Array(a.length).fill(false);
  const current = [];
  const result = [];
  const build = () => {
    if (current.length === a.length) {
      result.push([...current]);
      return;
    }
    for (let i = 0; i < a.length; i++) {
      if (used[i] || (i > 0 && a[i] === a[i - 1] && !used[i - 1])) continue;
      used[i] = true;
      current.push(a[i]);
      build();
      current.pop();
      used[i] = false;
    }
  };
  build();
  return result;
}
JS,
        'explanation' => '**Time** O(n × n!) in the worst case, **space** O(n) besides the output. Push a copy (`[...current]`): pushing `current` itself leaves you with many references to one empty array. Skipping early is much faster than removing duplicates with a set at the end.'],
    ['topic' => 'Constraint problems', 'difficulty' => 5,
        'stem' => 'Count the ways to place `n` queens on an n × n board so that none attack each other.',
        'starter' => 'function countQueens(n) {}',
        'approach' => 'Place one queen per row. Remember used columns and both diagonals: `row - column` is constant on one kind of diagonal and `row + column` on the other.',
        'code' => <<<'JS'
function countQueens(n) {
  const columns = new Set();
  const down = new Set();
  const up = new Set();
  const place = (row) => {
    if (row === n) return 1;
    let total = 0;
    for (let column = 0; column < n; column++) {
      if (columns.has(column) || down.has(row - column) || up.has(row + column)) continue;
      columns.add(column);
      down.add(row - column);
      up.add(row + column);
      total += place(row + 1);
      columns.delete(column);
      down.delete(row - column);
      up.delete(row + column);
    }
    return total;
  };
  return place(0);
}
JS,
        'explanation' => '**Time** about O(n!), **space** O(n). The sets make each check O(1) instead of scanning the board. Undo every change in backtracking. Bitmasks instead of sets are several times faster. Sudoku uses the same plan with row, column and box sets.'],
    ['topic' => 'Binary search trees', 'difficulty' => 3,
        'stem' => 'Return whether a binary tree is a valid search tree (left < node < right for whole subtrees). Nodes are `{ value, left, right }`.',
        'starter' => 'function isValidBST(root) {}',
        'approach' => 'Pass down the range that each node must stay in. Going left lowers the upper limit, and going right raises the lower limit.',
        'code' => <<<'JS'
function isValidBST(root, low = -Infinity, high = Infinity) {
  if (!root) return true;
  if (root.value <= low || root.value >= high) return false;
  return isValidBST(root.left, low, root.value) && isValidBST(root.right, root.value, high);
}
JS,
        'explanation' => '**Time** O(n), **space** O(h). Checking only a node against its children is the classic wrong answer: a value deep in the right subtree can be smaller than the root. An in-order walk that must keep rising also works.'],
    ['topic' => 'Lowest common ancestor', 'difficulty' => 4,
        'stem' => 'Return the lowest node of a binary tree that has both nodes `p` and `q` below it (a node counts as below itself). Both nodes are in the tree, which is **not** a search tree.',
        'starter' => 'function lowestCommonAncestor(root, p, q) {}',
        'approach' => 'Each call reports whether it found p, q or their ancestor. The first node that gets a result from both sides is the answer.',
        'code' => <<<'JS'
function lowestCommonAncestor(root, p, q) {
  if (!root || root === p || root === q) return root;
  const left = lowestCommonAncestor(root.left, p, q);
  const right = lowestCommonAncestor(root.right, p, q);
  if (left && right) return root;
  return left ?? right;
}
JS,
        'explanation' => '**Time** O(n), **space** O(h). In a search tree, walk down to the first value between p and q, in O(h). **Follow-ups:** if a node might be missing, count the nodes found; for many queries, use binary lifting, with O(n log n) preparation and O(log n) per query.'],
    ['topic' => 'Serialize and rebuild trees', 'difficulty' => 5,
        'stem' => 'Write `serialize(root)`, which turns a binary tree into a string, and `deserialize(text)`, which restores the same tree.',
        'starter' => "function serialize(root) {}\nfunction deserialize(text) {}",
        'approach' => 'Write the tree in preorder with a marker for empty children. With the markers, one traversal is enough to rebuild it in the same order.',
        'code' => <<<'JS'
function serialize(root) {
  const parts = [];
  const write = (node) => {
    if (!node) {
      parts.push('#');
      return;
    }
    parts.push(String(node.value));
    write(node.left);
    write(node.right);
  };
  write(root);
  return parts.join(',');
}

function deserialize(text) {
  const parts = text.split(',');
  let position = 0;
  const read = () => {
    const part = parts[position++];
    if (part === '#') return null;
    const node = { value: Number(part), left: null, right: null };
    node.left = read();
    node.right = read();
    return node;
  };
  return read();
}
JS,
        'explanation' => '**Time** and **space** O(n). An index is better than `parts.shift()`, which can make it O(n²). For text values, escape the comma and the marker. A very deep tree can overflow the call stack, so mention a level-order version.'],
    ['topic' => 'Serialize and rebuild trees', 'difficulty' => 4,
        'stem' => 'Rebuild a binary tree from its preorder and inorder traversals. All values are different.',
        'starter' => 'function buildTree(preorder, inorder) {}',
        'approach' => 'The next preorder value is the root. Its inorder position separates the left subtree from the right. Look positions up in a map.',
        'code' => <<<'JS'
function buildTree(preorder, inorder) {
  const position = new Map(inorder.map((value, index) => [value, index]));
  let next = 0;
  const build = (low, high) => {
    if (low > high) return null;
    const value = preorder[next++];
    const mid = position.get(value);
    const left = build(low, mid - 1);
    const right = build(mid + 1, high);
    return { value, left, right };
  };
  return build(0, inorder.length - 1);
}
JS,
        'explanation' => '**Time** O(n), **space** O(n). Searching with `indexOf` and slicing arrays makes it O(n²). Build the left side first, because preorder lists it first. Preorder with postorder is not enough when a node has one child.'],
    ['topic' => 'Tree paths and diameter', 'difficulty' => 5,
        'stem' => 'Return the largest sum along any path in a binary tree. A path follows parent-child links, can start and end anywhere, and has at least one node. Values can be negative.',
        'starter' => 'function maxPathSum(root) {}',
        'approach' => 'Each call does two things. It records the best path that bends at this node, using both sides. It returns the best path going up, which can use only one side.',
        'code' => <<<'JS'
function maxPathSum(root) {
  let best = -Infinity;
  const gain = (node) => {
    if (!node) return 0;
    const left = Math.max(0, gain(node.left));
    const right = Math.max(0, gain(node.right));
    best = Math.max(best, node.value + left + right);
    return node.value + Math.max(left, right);
  };
  gain(root);
  return best;
}
JS,
        'explanation' => '**Time** O(n), **space** O(h). `Math.max(0, …)` drops a side that would lower the sum. Start `best` at -Infinity and not 0, or a tree of negative values fails. The diameter and "longest path with equal values" use the same record-both, return-one pattern.'],
    ['topic' => 'Tries', 'difficulty' => 4,
        'stem' => 'Design a dictionary with `add(word)` and `search(pattern)`, where `.` in the pattern matches any one letter.',
        'starter' => "class WordDictionary {\n  add(word) {}\n  search(pattern) {}\n}",
        'approach' => 'Store the words in a trie. A normal letter follows one child, and a dot tries all children.',
        'code' => <<<'JS'
class WordDictionary {
  constructor() {
    this.root = { children: new Map(), isWord: false };
  }

  add(word) {
    let node = this.root;
    for (const letter of word) {
      if (!node.children.has(letter)) {
        node.children.set(letter, { children: new Map(), isWord: false });
      }
      node = node.children.get(letter);
    }
    node.isWord = true;
  }

  search(pattern, index = 0, node = this.root) {
    if (index === pattern.length) return node.isWord;
    if (pattern[index] === '.') {
      for (const child of node.children.values()) {
        if (this.search(pattern, index + 1, child)) return true;
      }
      return false;
    }
    const child = node.children.get(pattern[index]);
    return child ? this.search(pattern, index + 1, child) : false;
  }
}
JS,
        'explanation' => '**Time:** `add` takes O(L). `search` takes O(L) without dots, and can visit the whole trie with many dots. Return `isWord` at the end, or a prefix such as "ca" matches when only "cat" was added. For autocomplete, store the top few results on each node.'],
    ['topic' => 'Segment and Fenwick trees', 'difficulty' => 5,
        'stem' => 'Design a class over an array with `update(index, value)` and `sumRange(left, right)` (inclusive), both in O(log n).',
        'starter' => "class RangeSum {\n  constructor(nums) {}\n  update(index, value) {}\n  sumRange(left, right) {}\n}",
        'approach' => 'Use a Fenwick tree. Position i stores the sum of a block whose length is the lowest set bit of i. `i & -i` gives that bit, which moves between blocks.',
        'code' => <<<'JS'
class RangeSum {
  constructor(nums) {
    this.nums = new Array(nums.length).fill(0);
    this.tree = new Array(nums.length + 1).fill(0);
    nums.forEach((value, index) => this.update(index, value));
  }

  update(index, value) {
    const change = value - this.nums[index];
    this.nums[index] = value;
    for (let i = index + 1; i < this.tree.length; i += i & -i) this.tree[i] += change;
  }

  prefix(count) {
    let sum = 0;
    for (let i = count; i > 0; i -= i & -i) sum += this.tree[i];
    return sum;
  }

  sumRange(left, right) {
    return this.prefix(right + 1) - this.prefix(left);
  }
}
JS,
        'explanation' => '**Time** O(log n) for each operation, O(n log n) to build. **Space** O(n). Choose by need: prefix sums when nothing changes, a Fenwick tree for sums with updates, and a segment tree for minimum, maximum or updating whole ranges.'],
    ['topic' => 'Heap basics', 'difficulty' => 4,
        'stem' => 'Building a heap from an unsorted array, by sifting down from the last parent to the root, takes O(n) and not O(n log n). Why?',
        'options' => [
            ['Most nodes are near the bottom and move only a few levels, and the total adds up to O(n)', true],
            ['Sifting down is O(1)', false],
            ['The array is already almost a heap', false],
            ['Only half of the nodes are ever compared', false]],
        'explanation' => 'Half of the nodes are leaves and move 0 levels, a quarter move at most 1, an eighth at most 2. The sum n × (1/4 + 2/8 + 3/16 + …) is O(n). Inserting the items one by one sifts up, where most nodes are far from the root, and costs O(n log n).'],
    ['topic' => 'Top K and K-way merge', 'difficulty' => 5,
        'stem' => 'Merge `k` sorted arrays into one sorted array. There are N values in total. JavaScript has no built-in heap, so write the one you need.',
        'starter' => 'function mergeSorted(lists) {}',
        'approach' => 'Keep the current first item of each list in a min-heap. Take the smallest, then add the next item from the same list.',
        'code' => <<<'JS'
class MinHeap {
  constructor(compare) {
    this.compare = compare;
    this.items = [];
  }

  get size() {
    return this.items.length;
  }

  push(item) {
    const a = this.items;
    let i = a.push(item) - 1;
    while (i > 0) {
      const parent = (i - 1) >> 1;
      if (this.compare(a[i], a[parent]) >= 0) break;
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
          if (child < a.length && this.compare(a[child], a[smallest]) < 0) smallest = child;
        }
        if (smallest === i) break;
        [a[i], a[smallest]] = [a[smallest], a[i]];
        i = smallest;
      }
    }
    return top;
  }
}

function mergeSorted(lists) {
  const heap = new MinHeap((x, y) => x.value - y.value);
  lists.forEach((list, index) => {
    if (list.length > 0) heap.push({ value: list[0], index, position: 0 });
  });
  const result = [];
  while (heap.size > 0) {
    const { value, index, position } = heap.pop();
    result.push(value);
    const next = position + 1;
    if (next < lists[index].length) heap.push({ value: lists[index][next], index, position: next });
  }
  return result;
}
JS,
        'explanation' => '**Time** O(N log k), **space** O(k) besides the output. Practise the heap until you can write it in five minutes, because it also appears in Dijkstra, scheduling and median problems. Merging the lists in pairs has the same time and needs no heap.'],
    ['topic' => 'Two heaps', 'difficulty' => 5,
        'stem' => 'Numbers arrive one at a time. Describe a data structure with `add(number)` in O(log n) and `median()` in O(1). Then explain how you would change it if all numbers were between 0 and 100.',
        'expected' => <<<'MD'
**Structure:** keep the smaller half in a **max-heap** and the larger half in a **min-heap**. The sizes differ by at most one.

**add(number):**
1. Push the number to the max-heap.
2. Move the top of the max-heap to the min-heap. This keeps every value on the left at most as large as those on the right.
3. If the min-heap is now larger, move its top back.

**median():** the top of the max-heap for an odd count, or the average of both tops for an even count.

**Numbers from 0 to 100:** keep an array of 101 counters. `add` is O(1), and `median` walks at most 101 counters, which is also O(1). Memory no longer grows with the stream.
MD,
        'explanation' => 'Always passing the number through both heaps avoids special cases. **Follow-ups:** for a sliding window median, mark old values as deleted and remove them when they reach the top. For an approximate median of a huge stream over many machines, use a sketch such as t-digest.'],
    ['topic' => 'LFU cache', 'difficulty' => 5,
        'stem' => 'Design a cache with O(1) `get(key)` and `put(key, value)` that removes the **least frequently** used key when full. Break ties by removing the least recently used one. `get` returns -1 for a missing key.',
        'starter' => "class LFUCache {\n  constructor(capacity) {}\n  get(key) {}\n  put(key, value) {}\n}",
        'approach' => 'Group keys by how often they were used. Each group keeps its keys in order of use. Remember the lowest frequency, so the key to remove is the oldest one in that group.',
        'code' => <<<'JS'
class LFUCache {
  constructor(capacity) {
    this.capacity = capacity;
    this.entries = new Map(); // key -> { value, uses }
    this.groups = new Map(); // uses -> Set of keys, oldest first
    this.lowest = 0;
  }

  group(uses) {
    if (!this.groups.has(uses)) this.groups.set(uses, new Set());
    return this.groups.get(uses);
  }

  touch(key, entry) {
    const old = this.group(entry.uses);
    old.delete(key);
    if (old.size === 0) {
      this.groups.delete(entry.uses);
      if (this.lowest === entry.uses) this.lowest++;
    }
    entry.uses++;
    this.group(entry.uses).add(key);
  }

  get(key) {
    const entry = this.entries.get(key);
    if (!entry) return -1;
    this.touch(key, entry);
    return entry.value;
  }

  put(key, value) {
    if (this.capacity <= 0) return;
    const entry = this.entries.get(key);
    if (entry) {
      entry.value = value;
      this.touch(key, entry);
      return;
    }
    if (this.entries.size === this.capacity) {
      const keys = this.group(this.lowest);
      const [oldest] = keys;
      keys.delete(oldest);
      this.entries.delete(oldest);
    }
    this.entries.set(key, { value, uses: 1 });
    this.group(1).add(key);
    this.lowest = 1;
  }
}
JS,
        'explanation' => '**Time** O(1) for both, **space** O(capacity). `lowest` can simply rise by one, because the key just moved to that next group. A JavaScript `Set` keeps insertion order; in other languages, use a linked list per group. A weakness of LFU is that keys popular last month stay forever, so real systems let the counters decay.'],
    ['topic' => 'Randomized set', 'difficulty' => 4,
        'stem' => 'Design a set with `insert(value)`, `remove(value)` and `getRandom()`, all O(1) on average. `getRandom` must pick every value with equal chance. `insert` and `remove` return whether the set changed.',
        'starter' => "class RandomizedSet {\n  insert(value) {}\n  remove(value) {}\n  getRandom() {}\n}",
        'approach' => 'An array gives a random pick in O(1), and a map gives the index of a value. To remove a value, copy the last item into its place and shorten the array.',
        'code' => <<<'JS'
class RandomizedSet {
  constructor() {
    this.values = [];
    this.index = new Map();
  }

  insert(value) {
    if (this.index.has(value)) return false;
    this.index.set(value, this.values.length);
    this.values.push(value);
    return true;
  }

  remove(value) {
    if (!this.index.has(value)) return false;
    const position = this.index.get(value);
    const last = this.values[this.values.length - 1];
    this.values[position] = last;
    this.index.set(last, position);
    this.values.pop();
    this.index.delete(value);
    return true;
  }

  getRandom() {
    return this.values[Math.floor(Math.random() * this.values.length)];
  }
}
JS,
        'explanation' => '**Time** O(1) on average, **space** O(n). The order inside `remove` matters when the value is itself the last item: set the index of `last` first, then delete `value`. **Follow-up:** to allow duplicates, map each value to a set of indexes.'],
    ['topic' => 'Versioned key-value store', 'difficulty' => 4,
        'stem' => 'Design a store with `set(key, value, time)` and `get(key, time)`, which returns the value with the latest time that is at most `time`, or an empty string. Times for `set` always rise.',
        'starter' => "class VersionedStore {\n  set(key, value, time) {}\n  get(key, time) {}\n}",
        'approach' => 'Append to a history per key. It is already sorted by time, so binary search for the last entry that is not too new.',
        'code' => <<<'JS'
class VersionedStore {
  constructor() {
    this.history = new Map();
  }

  set(key, value, time) {
    if (!this.history.has(key)) this.history.set(key, []);
    this.history.get(key).push({ time, value });
  }

  get(key, time) {
    const entries = this.history.get(key) ?? [];
    let low = 0;
    let high = entries.length;
    while (low < high) {
      const mid = Math.floor((low + high) / 2);
      if (entries[mid].time <= time) low = mid + 1;
      else high = mid;
    }
    return low > 0 ? entries[low - 1].value : '';
  }
}
JS,
        'explanation' => '**Time** O(1) for `set` and O(log n) for `get`. **Space** O(total sets). **Follow-ups:** if times can arrive out of order, use a balanced tree; remove old versions with a time limit. This is close to how databases keep several versions of a row (MVCC).'],
    ['topic' => 'Iterators', 'difficulty' => 4,
        'stem' => 'Design an iterator over a nested list such as `[1, [2, [3]], []]` with `next()` and `hasNext()`. Do not flatten the whole list at the start.',
        'starter' => "class NestedIterator {\n  constructor(list) {}\n  hasNext() {}\n  next() {}\n}",
        'approach' => 'Keep a stack of positions, one for each open list. `hasNext` moves forward until the top points at a number, opening lists and closing finished ones.',
        'code' => <<<'JS'
class NestedIterator {
  constructor(list) {
    this.stack = [{ list, position: 0 }];
  }

  hasNext() {
    while (this.stack.length > 0) {
      const top = this.stack[this.stack.length - 1];
      if (top.position === top.list.length) {
        this.stack.pop();
        continue;
      }
      const item = top.list[top.position];
      if (!Array.isArray(item)) return true;
      top.position++;
      this.stack.push({ list: item, position: 0 });
    }
    return false;
  }

  next() {
    if (!this.hasNext()) return undefined;
    const top = this.stack[this.stack.length - 1];
    return top.list[top.position++];
  }
}
JS,
        'explanation' => '**Time** O(1) amortized per call, **space** O(depth). Calling `hasNext` several times must not skip values, and empty lists must not count as values: test both. A search tree iterator uses the same idea, with a stack of left children.'],
];
