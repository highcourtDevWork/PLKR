<?php

return [
    ['topic' => 'Time complexity and Big-O', 'difficulty' => 3,
        'stem' => <<<'MD'
What is the time complexity of this function?

```js
function f(n) {
  let count = 0;
  for (let i = n; i > 0; i = Math.floor(i / 2)) {
    for (let j = 0; j < i; j++) count++;
  }
  return count;
}
```
MD,
        'options' => [['O(n)', true], ['O(n log n)', false], ['O(log n)', false], ['O(n²)', false]],
        'explanation' => 'The inner loop runs n + n/2 + n/4 + … times, a geometric series that sums to less than 2n. Multiplying "log n outer steps" by "n inner steps" is the common mistake: the inner work shrinks on every step.'],
    ['topic' => 'Space complexity', 'difficulty' => 3,
        'stem' => 'A recursive DFS visits a binary tree with n nodes and height h, using no extra collections. What is its auxiliary space?',
        'options' => [['O(1), because it stores nothing', false], ['O(h), which is O(n) for a skewed tree', true], ['Always O(log n)', false], ['Always O(n)', false]],
        'explanation' => 'Every active call takes a stack frame, and at most h calls are active at once. That is O(log n) only when the tree is balanced. Say both cases in an interview.'],
    ['topic' => 'Amortized analysis', 'difficulty' => 3,
        'stem' => 'A dynamic array grows by a fixed 100 slots, instead of doubling, whenever it is full. What does it cost to push n items one by one?',
        'options' => [['O(n) in total, so O(1) amortized per push', false], ['O(n log n) in total', false], ['O(n²) in total, so O(n) amortized per push', true], ['O(100n), which is O(n) in total', false]],
        'explanation' => 'There are n/100 resizes, and they copy 100 + 200 + 300 + … items, which is O(n²). Doubling copies 1 + 2 + 4 + … + n < 2n items, which gives O(1) amortized. Growth must be geometric.'],
    ['topic' => 'Two pointers', 'difficulty' => 3,
        'stem' => 'A sorted array contains duplicates. Edit it in place so each value appears **at most twice**, and return the new length. Use O(1) extra space.',
        'starter' => 'function keepTwo(nums) {}',
        'approach' => 'Keep a write index. In a sorted array, a value may be written unless it equals the value two places before the write position.',
        'code' => <<<'JS'
function keepTwo(nums) {
  let write = 0;
  for (const value of nums) {
    if (write < 2 || value !== nums[write - 2]) nums[write++] = value;
  }
  return write;
}
JS,
        'explanation' => '**Time** O(n), **space** O(1). Compare with `nums[write - 2]`, the kept part, and not with `nums[read - 2]`, which may have been overwritten. Replace 2 with k to allow k copies.'],
    ['topic' => '3Sum', 'difficulty' => 4,
        'stem' => 'Return every unique triplet of values in `nums` that sums to 0. The result must not contain the same triplet twice.',
        'starter' => 'function threeSum(nums) {}',
        'approach' => 'Sort. Fix each first value, then find the other two with pointers moving inward. Skip equal neighbours at both levels to avoid duplicates.',
        'code' => <<<'JS'
function threeSum(nums) {
  const a = [...nums].sort((x, y) => x - y);
  const result = [];
  for (let i = 0; i < a.length - 2 && a[i] <= 0; i++) {
    if (i > 0 && a[i] === a[i - 1]) continue;
    let left = i + 1;
    let right = a.length - 1;
    while (left < right) {
      const sum = a[i] + a[left] + a[right];
      if (sum < 0) left++;
      else if (sum > 0) right--;
      else {
        result.push([a[i], a[left], a[right]]);
        left++;
        right--;
        while (left < right && a[left] === a[left - 1]) left++;
      }
    }
  }
  return result;
}
JS,
        'explanation' => '**Time** O(n²), **space** O(n) for the sorted copy. In JavaScript, `sort()` without a comparator sorts numbers as text: `[10, 9, 1]` becomes `[1, 10, 9]`. **Follow-up:** k-sum fixes values recursively and ends in the same two-pointer step.'],
    ['topic' => 'Container with most water', 'difficulty' => 3,
        'stem' => 'You look for two walls that hold the most water, with one pointer at each end. Why is it safe to move only the pointer at the **shorter** wall?',
        'options' => [
            ['The taller wall is always part of the best answer', false],
            ['The array is sorted by height', false],
            ['Moving the taller wall would skip an index', false],
            ['Any narrower container that keeps the shorter wall is still limited by that wall, so it cannot hold more', true]],
        'explanation' => 'Area = width × the shorter height. Keeping the shorter wall while the width shrinks can never improve the area, so every pair using that wall can be dropped. This argument turns O(n²) into O(n).'],
    ['topic' => 'Trapping rain water', 'difficulty' => 4,
        'stem' => '`heights` describes bars of width 1. How much rain water is trapped between them? Aim for O(1) extra space.',
        'starter' => 'function trapWater(heights) {}',
        'approach' => 'Water above a bar is `min(tallest on the left, tallest on the right) - height`. Move the pointer on the lower side: its limit is already known, because something at least as tall stands on the other side.',
        'code' => <<<'JS'
function trapWater(heights) {
  let left = 0;
  let right = heights.length - 1;
  let maxLeft = 0;
  let maxRight = 0;
  let water = 0;
  while (left < right) {
    if (heights[left] < heights[right]) {
      maxLeft = Math.max(maxLeft, heights[left]);
      water += maxLeft - heights[left++];
    } else {
      maxRight = Math.max(maxRight, heights[right]);
      water += maxRight - heights[right--];
    }
  }
  return water;
}
JS,
        'explanation' => '**Time** O(n), **space** O(1). Start by explaining the simpler version with two arrays of left and right maximums (O(n) space), then optimize. A monotonic stack also works. **Follow-up:** the 2D version uses a min-heap from the border inward.'],
    ['topic' => 'Longest substring without repeating characters', 'difficulty' => 3,
        'stem' => 'Return the length of the longest substring of `s` in which no character repeats.',
        'starter' => 'function longestUnique(s) {}',
        'approach' => 'Slide a window and remember the last index of each character. When a character repeats inside the window, jump the start to just after its previous position.',
        'code' => <<<'JS'
function longestUnique(s) {
  const lastSeen = new Map();
  let start = 0;
  let best = 0;
  for (let end = 0; end < s.length; end++) {
    const previous = lastSeen.get(s[end]);
    if (previous !== undefined && previous >= start) start = previous + 1;
    lastSeen.set(s[end], end);
    best = Math.max(best, end - start + 1);
  }
  return best;
}
JS,
        'explanation' => '**Time** O(n), **space** O(k) for k distinct characters. The check `previous >= start` matters: for `"abba"`, the old `a` is outside the window, and jumping back to it would give a wrong answer.'],
    ['topic' => 'Minimum window substring', 'difficulty' => 5,
        'stem' => 'Return the shortest substring of `s` that contains every character of `t`, including repeated ones. Return an empty string when there is none.',
        'starter' => 'function minWindow(s, t) {}',
        'approach' => 'Count what is needed. Expand the right side until nothing is missing, then shrink the left side while the window stays valid, recording the shortest one.',
        'code' => <<<'JS'
function minWindow(s, t) {
  if (!t) return '';
  const need = new Map();
  for (const c of t) need.set(c, (need.get(c) ?? 0) + 1);
  let missing = t.length;
  let start = 0;
  let bestStart = 0;
  let bestLength = Infinity;
  for (let end = 0; end < s.length; end++) {
    if (need.has(s[end])) {
      if (need.get(s[end]) > 0) missing--;
      need.set(s[end], need.get(s[end]) - 1);
    }
    while (missing === 0) {
      if (end - start + 1 < bestLength) {
        bestStart = start;
        bestLength = end - start + 1;
      }
      const c = s[start++];
      if (need.has(c)) {
        need.set(c, need.get(c) + 1);
        if (need.get(c) > 0) missing++;
      }
    }
  }
  return bestLength === Infinity ? '' : s.slice(bestStart, bestStart + bestLength);
}
JS,
        'explanation' => '**Time** O(|s| + |t|): each index enters and leaves the window once. **Space** O(k). A negative count means the window holds spare copies. Comparing two full maps on every step is the usual slow version.'],
    ['topic' => 'Sliding window', 'difficulty' => 4,
        'stem' => 'You may replace at most `k` characters of an uppercase string. What is the longest run of one repeated letter you can get?',
        'starter' => 'function longestAfterReplace(s, k) {}',
        'approach' => 'A window works when `window length - count of its most common letter <= k`. Grow it, and move the start by one when it stops working.',
        'code' => <<<'JS'
function longestAfterReplace(s, k) {
  const count = new Map();
  let start = 0;
  let maxCount = 0;
  for (let end = 0; end < s.length; end++) {
    count.set(s[end], (count.get(s[end]) ?? 0) + 1);
    maxCount = Math.max(maxCount, count.get(s[end]));
    if (end - start + 1 - maxCount > k) {
      count.set(s[start], count.get(s[start]) - 1);
      start++;
    }
  }
  return s.length - start;
}
JS,
        'explanation' => '**Time** O(n), **space** O(1) for 26 letters. Interviewers often ask why `maxCount` never has to decrease: only a higher count can produce a longer window, so a stale maximum never creates a wrong, longer answer.'],
    ['topic' => 'Sliding window', 'difficulty' => 5,
        'stem' => 'Count the subarrays of `nums` that contain **exactly** `k` different values.',
        'starter' => 'function exactlyKDistinct(nums, k) {}',
        'approach' => '"Exactly k" is hard for a window, because shrinking and growing can both keep it valid. "At most k" is easy, and exactly(k) = atMost(k) - atMost(k - 1).',
        'code' => <<<'JS'
function exactlyKDistinct(nums, k) {
  const atMost = (limit) => {
    const count = new Map();
    let start = 0;
    let total = 0;
    for (let end = 0; end < nums.length; end++) {
      count.set(nums[end], (count.get(nums[end]) ?? 0) + 1);
      while (count.size > limit) {
        const left = nums[start++];
        if (count.get(left) === 1) count.delete(left);
        else count.set(left, count.get(left) - 1);
      }
      total += end - start + 1;
    }
    return total;
  };
  return atMost(k) - atMost(k - 1);
}
JS,
        'explanation' => '**Time** O(n), **space** O(k). `end - start + 1` counts all valid subarrays that finish at `end`. The same subtraction solves "exactly k odd numbers" and "binary subarrays with sum k".'],
    ['topic' => 'Prefix sums', 'difficulty' => 4,
        'stem' => 'Count the contiguous subarrays whose sum equals `k`. The numbers can be negative.',
        'starter' => 'function countSubarrays(nums, k) {}',
        'approach' => 'A subarray sum is the difference of two prefix sums. At each prefix, add the number of earlier prefixes equal to `prefix - k`.',
        'code' => <<<'JS'
function countSubarrays(nums, k) {
  const seen = new Map([[0, 1]]);
  let prefix = 0;
  let total = 0;
  for (const value of nums) {
    prefix += value;
    total += seen.get(prefix - k) ?? 0;
    seen.set(prefix, (seen.get(prefix) ?? 0) + 1);
  }
  return total;
}
JS,
        'explanation' => '**Time** O(n), **space** O(n). The starting entry `0 → 1` covers subarrays that begin at index 0. A sliding window fails here: with negative numbers, extending the window does not always raise the sum.'],
    ['topic' => 'Prefix sums', 'difficulty' => 3,
        'stem' => 'Return an array where each position holds the product of all **other** numbers. Do not use division, and use only O(1) space besides the result.',
        'starter' => 'function productExceptSelf(nums) {}',
        'approach' => 'Fill the result with the product of everything to the left, then go backwards and multiply by the product of everything to the right.',
        'code' => <<<'JS'
function productExceptSelf(nums) {
  const result = new Array(nums.length);
  let left = 1;
  for (let i = 0; i < nums.length; i++) {
    result[i] = left;
    left *= nums[i];
  }
  let right = 1;
  for (let i = nums.length - 1; i >= 0; i--) {
    result[i] *= right;
    right *= nums[i];
  }
  return result;
}
JS,
        'explanation' => '**Time** O(n), **space** O(1) besides the output. Division breaks as soon as the input has a zero, which is why interviewers forbid it.'],
    ['topic' => "Kadane's algorithm", 'difficulty' => 4,
        'stem' => 'The array is circular: a subarray may wrap from the end to the start. Return the largest sum of a non-empty subarray.',
        'starter' => 'function maxCircular(nums) {}',
        'approach' => 'The best subarray either does not wrap (normal Kadane) or wraps, which leaves out a middle part. For the second case, the answer is `total - smallest subarray sum`.',
        'code' => <<<'JS'
function maxCircular(nums) {
  let total = 0;
  let currentMax = 0;
  let currentMin = 0;
  let best = -Infinity;
  let worst = Infinity;
  for (const value of nums) {
    currentMax = Math.max(currentMax + value, value);
    best = Math.max(best, currentMax);
    currentMin = Math.min(currentMin + value, value);
    worst = Math.min(worst, currentMin);
    total += value;
  }
  return best < 0 ? best : Math.max(best, total - worst);
}
JS,
        'explanation' => '**Time** O(n), **space** O(1). When every number is negative, the smallest subarray is the whole array and `total - worst` is 0, an empty subarray. The `best < 0` check handles that.'],
    ['topic' => "Kadane's algorithm", 'difficulty' => 4,
        'stem' => 'Return the largest **product** of a non-empty contiguous subarray. Numbers can be negative or zero.',
        'starter' => 'function maxProduct(nums) {}',
        'approach' => 'Keep both the largest and the smallest product ending here: a negative number turns the smallest into the largest.',
        'code' => <<<'JS'
function maxProduct(nums) {
  let high = nums[0];
  let low = nums[0];
  let best = nums[0];
  for (let i = 1; i < nums.length; i++) {
    const value = nums[i];
    const options = [value, high * value, low * value];
    high = Math.max(...options);
    low = Math.min(...options);
    best = Math.max(best, high);
  }
  return best;
}
JS,
        'explanation' => '**Time** O(n), **space** O(1). Compute both new values before overwriting `high`, or `low` is calculated from the wrong one. A zero resets the run, because `value` alone is one of the options.'],
    ['topic' => 'Matrix problems', 'difficulty' => 3,
        'stem' => 'Return the elements of an m × n matrix in spiral order, clockwise from the top left.',
        'starter' => 'function spiralOrder(matrix) {}',
        'approach' => 'Keep four borders. Walk the top row, right column, bottom row and left column, moving a border inward after each walk.',
        'code' => <<<'JS'
function spiralOrder(matrix) {
  const result = [];
  let top = 0;
  let bottom = matrix.length - 1;
  let left = 0;
  let right = (matrix[0]?.length ?? 0) - 1;
  while (top <= bottom && left <= right) {
    for (let c = left; c <= right; c++) result.push(matrix[top][c]);
    top++;
    for (let r = top; r <= bottom; r++) result.push(matrix[r][right]);
    right--;
    if (top <= bottom) {
      for (let c = right; c >= left; c--) result.push(matrix[bottom][c]);
      bottom--;
    }
    if (left <= right) {
      for (let r = bottom; r >= top; r--) result.push(matrix[r][left]);
      left++;
    }
  }
  return result;
}
JS,
        'explanation' => '**Time** O(m × n), **space** O(1) besides the output. The two `if` checks stop a single remaining row or column from being read twice. Test with 1 × n and n × 1.'],
    ['topic' => 'Merge intervals', 'difficulty' => 3,
        'stem' => 'Merge all overlapping `[start, end]` intervals. Intervals that only touch, such as `[1, 4]` and `[4, 5]`, also merge.',
        'starter' => 'function mergeIntervals(intervals) {}',
        'approach' => 'Sort by start. Each interval either overlaps the last merged one, so extend its end, or starts a new group.',
        'code' => <<<'JS'
function mergeIntervals(intervals) {
  const sorted = [...intervals].sort((a, b) => a[0] - b[0]);
  const merged = [];
  for (const [start, end] of sorted) {
    const last = merged[merged.length - 1];
    if (last && start <= last[1]) last[1] = Math.max(last[1], end);
    else merged.push([start, end]);
  }
  return merged;
}
JS,
        'explanation' => '**Time** O(n log n), **space** O(n). Use `Math.max` for the end: `[1, 10]` fully contains `[2, 3]`. Ask whether touching intervals count as overlapping before you write code.'],
    ['topic' => 'Cyclic sort and index marking', 'difficulty' => 5,
        'stem' => 'Find the smallest positive integer that is missing from an unsorted array, in O(n) time and O(1) extra space.',
        'starter' => 'function firstMissingPositive(nums) {}',
        'approach' => 'For n numbers, the answer is between 1 and n + 1. Put each value v from 1 to n at index v - 1, then return the first index that holds the wrong value.',
        'code' => <<<'JS'
function firstMissingPositive(nums) {
  const n = nums.length;
  for (let i = 0; i < n; i++) {
    while (nums[i] >= 1 && nums[i] <= n && nums[nums[i] - 1] !== nums[i]) {
      const target = nums[i] - 1;
      [nums[i], nums[target]] = [nums[target], nums[i]];
    }
  }
  for (let i = 0; i < n; i++) {
    if (nums[i] !== i + 1) return i + 1;
  }
  return n + 1;
}
JS,
        'explanation' => '**Time** O(n), even with the nested loop: each swap puts one value in its final place, so there are at most n swaps. **Space** O(1), but the input changes, so say that. Comparing the target slot with the value prevents an endless loop on duplicates.'],
    ['topic' => 'Next permutation', 'difficulty' => 4,
        'stem' => 'Rearrange `nums` in place into the next larger ordering of its values. If it is already the largest, make it the smallest.',
        'starter' => 'function nextPermutation(nums) {}',
        'approach' => 'From the right, find the first value smaller than its neighbour (the pivot). Swap it with the last larger value to its right, then reverse the part after the pivot.',
        'code' => <<<'JS'
function nextPermutation(nums) {
  const swap = (i, j) => ([nums[i], nums[j]] = [nums[j], nums[i]]);
  let pivot = nums.length - 2;
  while (pivot >= 0 && nums[pivot] >= nums[pivot + 1]) pivot--;
  if (pivot >= 0) {
    let next = nums.length - 1;
    while (nums[next] <= nums[pivot]) next--;
    swap(pivot, next);
  }
  for (let i = pivot + 1, j = nums.length - 1; i < j; i++, j--) swap(i, j);
  return nums;
}
JS,
        'explanation' => '**Time** O(n), **space** O(1). The part after the pivot is in descending order and stays so after the swap, so reversing it gives the smallest ending. The comparisons need `>=` and `<=` to handle duplicates.'],
    ['topic' => 'Dutch national flag partitioning', 'difficulty' => 3,
        'stem' => 'An array holds only 0, 1 and 2. Sort it in place in one pass, without counting.',
        'starter' => 'function sortThree(nums) {}',
        'approach' => 'Keep three regions: zeros on the left, twos on the right, and an unknown part that the middle pointer works through.',
        'code' => <<<'JS'
function sortThree(nums) {
  const swap = (i, j) => ([nums[i], nums[j]] = [nums[j], nums[i]]);
  let low = 0;
  let mid = 0;
  let high = nums.length - 1;
  while (mid <= high) {
    if (nums[mid] === 0) swap(low++, mid++);
    else if (nums[mid] === 2) swap(mid, high--);
    else mid++;
  }
  return nums;
}
JS,
        'explanation' => '**Time** O(n), **space** O(1). Do not advance `mid` after swapping with `high`: that value has not been checked yet. Three-way quicksort uses the same partition to handle many equal keys.'],
    ['topic' => 'String matching: KMP and rolling hash', 'difficulty' => 5,
        'stem' => 'Return the first index of `pattern` in `text`, or -1. It must run in O(n + m), even for input such as `"aaaa…ab"`.',
        'starter' => 'function kmpSearch(text, pattern) {}',
        'approach' => 'Build a table with the length of the longest proper prefix that is also a suffix, for each prefix of the pattern. On a mismatch, fall back using the table instead of moving back in the text.',
        'code' => <<<'JS'
function kmpSearch(text, pattern) {
  if (!pattern) return 0;
  const lps = new Array(pattern.length).fill(0);
  for (let i = 1, length = 0; i < pattern.length; i++) {
    while (length > 0 && pattern[i] !== pattern[length]) length = lps[length - 1];
    if (pattern[i] === pattern[length]) length++;
    lps[i] = length;
  }
  for (let i = 0, matched = 0; i < text.length; i++) {
    while (matched > 0 && text[i] !== pattern[matched]) matched = lps[matched - 1];
    if (text[i] === pattern[matched]) matched++;
    if (matched === pattern.length) return i - matched + 1;
  }
  return -1;
}
JS,
        'explanation' => '**Time** O(n + m), **space** O(m). The text index never moves back, and `matched` can only drop as often as it rose. The same table solves "shortest repeating unit" and "add the fewest letters in front to make a palindrome".'],
    ['topic' => 'String matching: KMP and rolling hash', 'difficulty' => 3,
        'stem' => 'In Rabin-Karp search, the rolling hash of a window equals the hash of the pattern. What should you do next?',
        'options' => [
            ['Report a match, because equal hashes mean equal strings', false],
            ['Compare the characters, because different strings can have the same hash', true],
            ['Recalculate the window hash from scratch', false],
            ['Move forward by the length of the pattern', false]],
        'explanation' => 'Skipping the check can report false matches. The average time is O(n + m), but many collisions make it O(n × m). A large prime modulus with a random base, or two hashes, makes collisions very unlikely.'],
    ['topic' => 'Hash map patterns', 'difficulty' => 3,
        'stem' => 'An interviewer asks: "You said the hash map lookup is O(1). When is that false?" Which answer is best?',
        'options' => [
            ['It is always O(1), by definition', false],
            ['It becomes O(log n) as soon as the map is resized', false],
            ['O(1) is the average. Many collisions can make it O(n), and hashing a long string key costs its length', true],
            ['It is only O(1) when the keys are inserted in sorted order', false]],
        'explanation' => 'Good hash functions and resizing keep the average constant. Java\'s `HashMap` turns long buckets into balanced trees, for O(log n) in the worst case. In "group anagrams", building the keys costs O(n × k), which candidates often leave out.'],
    ['topic' => 'Hash sets', 'difficulty' => 4,
        'stem' => 'Return the length of the longest run of consecutive integers (such as 3, 4, 5, 6) in an unsorted array, in O(n).',
        'starter' => 'function longestConsecutive(nums) {}',
        'approach' => 'Put the values in a set. Count upward only from values that start a run, meaning `value - 1` is not in the set.',
        'code' => <<<'JS'
function longestConsecutive(nums) {
  const values = new Set(nums);
  let best = 0;
  for (const value of values) {
    if (values.has(value - 1)) continue;
    let end = value;
    while (values.has(end + 1)) end++;
    best = Math.max(best, end - value + 1);
  }
  return best;
}
JS,
        'explanation' => '**Time** O(n): each value is counted in only one run. Without the "start of a run" check it becomes O(n²). **Space** O(n). Loop over the set, not the array, so duplicates do not repeat the work.'],
    ['topic' => 'Top K frequent elements', 'difficulty' => 3,
        'stem' => 'Return the `k` most frequent values in `nums`, in better than O(n log n) time.',
        'starter' => 'function topKFrequent(nums, k) {}',
        'approach' => 'Count each value. A count is at most n, so use the count as an index into buckets, and read the buckets from the highest count down.',
        'code' => <<<'JS'
function topKFrequent(nums, k) {
  const count = new Map();
  for (const value of nums) count.set(value, (count.get(value) ?? 0) + 1);
  const buckets = Array.from({ length: nums.length + 1 }, () => []);
  for (const [value, times] of count) buckets[times].push(value);
  const result = [];
  for (let times = nums.length; times > 0 && result.length < k; times--) {
    result.push(...buckets[times]);
  }
  return result.slice(0, k);
}
JS,
        'explanation' => '**Time** O(n), **space** O(n). A min-heap of size k takes O(n log k) and suits a stream or a small k. Ask how to order ties.'],
];
