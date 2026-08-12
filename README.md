# BM UNION SCHOOL & COLLEGE — RESULT SYSTEM

## NEW CHAT MASTER TRANSFER SUMMARY

আমি একটি PHP/MySQL ভিত্তিক **School Result Management System** নিয়ে কাজ করছি। এই summary-কে নতুন chat-এর **project context / source of truth** হিসেবে ধরবে। কোনো পুরোনো rule নিজের থেকে guess করবে না। আমি current PHP file upload করলে সেই file-টাই final base হিসেবে ব্যবহার করবে।

---

## 1. Project Environment

### Localhost

```text
http://localhost/bmsheba/result_system/
```

সাধারণ project path:

```text
C:\xampp\htdocs\bmsheba\result_system\
```

### Live / cPanel

```text
https://bmsheba.bmusc.edu.bd/bmsheba/result_system/
```

cPanel path:

```text
public_html/bmsheba/result_system/
```

### Database

Local:

```text
Result DB     = school_result_db
Attendance DB = attendance
```

Live:

```text
Result DB     = mytkxyz1_school_result_db
Attendance DB = mytkxyz1_attendance
```

Code-এ host অনুযায়ী DB switch করা হয়।

---

# 2. Important Main Files

```text
result_system/view_marksheet_print.php
result_system/view_marksheet_print_junior.php
result_system/view_marksheet_print_senior.php
result_system/view_result.php
result_system/class_merit_list.php
result_system/result_overview.php
result_system/set_optional_subject.php
result_system/mark_entry.php
result_system/mark_entry_subject.php
result_system/db_config.php
```

কোনো modification করার আগে আমি যে **current file upload করব সেটাকে base** ধরবে।

---

# 3. Class 6–8 Marksheet Final Rules

Class:

```text
6
7
8
```

### Bangla Combined

```text
BANGLA-I + BANGLA-II
```

একটি combined subject হিসেবে GPA/Pass-Fail হবে।

Paper আলাদাভাবে final fail হবে না।

### English Combined

```text
ENGLISH-I + ENGLISH-II
```

একটি combined subject হিসেবে GPA/Pass-Fail হবে।

### GPA

Class 6–8:

```text
Final GPA = Total GP ÷ 7
```

Maximum:

```text
5.00
```

### Extra Subjects

Junior marksheet-এ:

```text
Physical Education
Agriculture / Agriculture related extra subject
```

configured extra subject হলে:

```text
Final Total-এ যোগ হবে না
GPA-তে যোগ হবে না
Fail condition-এ ধরা হবে না
```

Extra Subject আলাদা table-এ দেখাবে।

### Position

Pass student-এর Position GPA ভিত্তিক।

```text
Higher GPA = better Position
Same GPA = Same Position
Total Mark position-এর জন্য ব্যবহার হবে না
```

Final LG `F` হলে:

```text
Position = Fail
```

---

# 4. Class 9–10 Group Detection

Section থেকেই group FIRST determine করতে হবে।

### Science

```text
SC-A1
SC-A2
S.C-A1
S.C-A2
```

=> Science

### Business Studies / Commerce

```text
B.S-A
B.S-B
B.S-C
BS-A
BS-B
BS-C
```

=> Commerce / B.S

### Humanities

```text
Hum-A
Humanities
Arts related section
```

=> Arts / Humanities

Marks দেখে group guess করা primary method হবে না।

---

# 5. Class 9–10 Common Subjects

সব group-এর common subject:

```text
BANGLA-I
BANGLA-II
ENGLISH-I
ENGLISH-II
MATHEMATICS
ICT
RELIGION
PHYSICAL EDUCATION & HEALTH
CAREER EDUCATION
```

---

# 6. Science Subjects

Science section:

```text
BGS
HIGHER MATH
BIOLOGY
CHEMISTRY
PHYSICS
```

Optional হতে পারে:

```text
Higher Math
অথবা
Biology
```

দুটো একসাথে Optional হবে না।

---

# 7. Commerce / Business Studies Subjects

Commerce:

```text
SCIENCE
ACCOUNTING
BUSINESS ENTREPRENEURSHIP
FINANCE & BANKING
AGRI STUDIES / AGRICULTURE
```

Commerce-এ:

```text
AGRI STUDIES
```

Optional subject হতে পারে।

Agri optional হলেও **MAIN subject table-এই থাকবে**।

Extra Subject table-এ যাবে না।

---

# 8. Humanities Subjects

Humanities:

```text
SCIENCE
CIVICS
GEOGRAPHY
HISTORY
AGRI STUDIES / AGRICULTURE
```

Agri optional হলেও MAIN table-এ থাকবে।

---

# 9. Senior Extra Subjects

Class 9–10-এ শুধু:

```text
PHYSICAL EDUCATION & HEALTH
CAREER EDUCATION
```

Extra Subject।

এগুলো:

```text
Final Total থেকে বাদ
GPA থেকে বাদ
Fail condition থেকে বাদ
```

Marksheet-এর নিচে Extra Subject table-এ দেখাবে।

বর্তমান desired order:

```text
TOTAL RESULT
↓
EXTRA SUBJECT
↓
POSITION / COMMENT
```

---

# 10. Optional / 4th Subject Source of Truth

সবচেয়ে গুরুত্বপূর্ণ rule:

```text
students.optional_subject_id
```

Optional subject নির্ধারণের **source of truth**।

Science হলেই Higher Math automatic optional করা যাবে না।

---

# 11. Localhost vs cPanel Optional ID Problem

Localhost এবং cPanel-এ একই subject-এর database `subjects.id` আলাদা হতে পারে।

Example:

```text
Live Biology ID  = 55
Local Biology ID = 72
```

তাই শুধু:

```php
$student['optional_subject_id'] === $subject['id']
```

দিয়ে optional determine করা যাবে না।

Correct resolution:

```text
optional_subject_id
→ saved subject name
→ normalized key
→ current class subject ID
```

Normalized keys:

```text
Biology                   => biology
Higher Math               => highermath
Higher Mathematics        => highermath
Agri Studies              => agriculture
Agriculture               => agriculture
```

Old/duplicate subject ID-তে mark save থাকলেও same:

```text
Student + Exam + normalized subject name
```

দিয়ে actual mark resolve করতে হবে।

---

# 12. Optional Subject Display

Selected optional subject-এর পাশে:

```text
(Opt)
```

দেখাবে।

Example:

```text
BIOLOGY (Opt)
HIGHER MATH (Opt)
AGRI STUDIES (Opt)
```

---

# 13. Optional Subject Mark Bonus Rule

Optional subject-এর required component **প্রতিটি আলাদাভাবে pass করতে হবে**।

Example:

```text
CQ        50 → Pass 17
MCQ       25 → Pass 8
Practical 25 → Pass 8
```

যেকোনো required component fail করলে:

```text
Opt Bonus Mark = 0
Opt Bonus GP   = 0
```

Total 50 হলেও CQ fail হলে:

```text
50 - 40 = 10
```

যোগ হবে না।

Final:

```text
Opt Bonus = 0
```

সব required component pass করলে:

```text
Optional Mark Bonus = max(0, Optional Total - 40)
```

Example:

```text
Optional Total = 80
Bonus Mark     = 40
```

---

# 14. Optional GP Bonus

Optional subject pass হলে:

```text
Optional GP Bonus = GP - 2.00
```

Minimum:

```text
0
```

Example:

```text
Optional GP = 5.00
GP Bonus    = 3.00
```

---

# 15. Senior Total Result Display

Expected format:

```text
TOTAL RESULT:
(Main: 845 + Opt Bonus: 40)

885
A+
46.00
(+3.00 Bonus)
5.00
(TGP ÷ 9)
```

Meaning:

```text
Main Total       = 845
Optional Mark    = 80
Opt Bonus        = 80 - 40 = 40
Final Total      = 885
```

Full optional mark `80` main total-এ যোগ হবে না।

শুধু:

```text
40
```

যোগ হবে।

---

# 16. Senior GPA

Class 9–10:

```text
Final GPA = Total GP ÷ 9
```

Maximum:

```text
5.00
```

Optional GP bonus Total GP-এর সাথে যোগ হবে।

---

# 17. Bangla / English Combined Pass — Class 6–10

সব class 6–10:

```text
BANGLA-I + BANGLA-II = Combined Bangla
ENGLISH-I + ENGLISH-II = Combined English
```

Combined pass হলে:

```text
BANGLA-I
BANGLA-II
ENGLISH-I
ENGLISH-II
```

আলাদা fail হিসেবে দেখাবে না।

Combined fail হলে Fail Analysis-এ শুধু:

```text
Bangla
```

অথবা:

```text
English
```

একবার দেখাবে।

---

# 18. Senior Position Final Rule

Class 9–10 marksheet:

```text
Pass আগে
→ Displayed GPA (2 decimal) বেশি হলে ভালো Position
→ Total Mark একদম বিবেচনা হবে না
→ Same GPA হলে Same Position
```

Dense ranking example:

```text
5.00 → 1st
5.00 → 1st
4.80 → 2nd
4.80 → 2nd
4.50 → 3rd
```

Roll শুধু equal GPA student-এর display order stable রাখতে ব্যবহার করা যেতে পারে।

Roll Position পরিবর্তন করবে না।

### Fail Student

Final LG:

```text
F
```

হলে:

```text
Position = Fail
```

কোনো:

```text
1st
2nd
5th
```

দেখাবে না।

---

# 19. Marksheet Design Requirements

Senior এবং Junior marksheet:

```text
A4 Portrait
One Student = One Page
```

Header:

```text
BM UNION SCHOOL & COLLEGE
Bandar, Narayanganj
School Logo
ACADEMIC TRANSCRIPT
Exam Title
GRADING SYSTEM
```

Full-page school logo watermark থাকবে।

Watermark CSS example:

```css
.page-container::before {
    content: "";
    position: absolute;
    inset: 0;
    background-image: url('../assets/logo.png');
    background-repeat: no-repeat;
    background-position: center center;
    background-size: 180mm auto;
    opacity: 0.07;
    z-index: 0;
    pointer-events: none;
}
```

`opacity` বাড়ালে watermark dark হবে।

`background-size` বাড়ালে watermark বড় হবে।

---

# 20. Signature

Bottom-এ:

```text
Class Teacher
Guardian
Headmaster
```

থাকবে।

---

# 21. Merit List

File:

```text
class_merit_list.php
```

Merit List calculation অবশ্যই marksheet-এর result-এর সাথে match করতে হবে।

Class 6–8:

```text
Bangla combined
English combined
Extra subject excluded
GPA ÷ 7
```

Class 9–10:

```text
Group filter
Bangla combined
English combined
Physical/Career excluded
Optional rule
GPA ÷ 9
```

Marksheet Pass হলে Merit List ভুল করে Fail দেখানো যাবে না।

Total Mark-ও marksheet-এর exact Final Total হতে হবে।

---

# 22. Tabulation Sheet

File:

```text
view_result.php
```

Tabulation Final Total অবশ্যই marksheet-এর Final Total-এর সাথে match করবে।

Example:

```text
Main = 259
Agri Optional = 46
Component fail
Opt Bonus = 0

Marksheet Total = 259
Tabulation Total = 259
```

ভুল:

```text
259 + 46 = 305
```

হবে না।

Science:

```text
Biology / Higher Math
```

saved optional subject অনুযায়ী resolve করতে হবে।

Commerce / Humanities:

```text
Agri Studies
```

optional হিসেবে handle হবে।

---

# 23. Result Overview Page

File:

```text
result_overview.php
```

Admin এবং Class Teacher-এর জন্য করা হয়েছে।

Shows:

```text
Total Student
Appeared
Pass
Fail
Not Appeared
Pass %
Class Wise Summary
Section Wise Summary
Class 9/10 Group
```

Admin:

```text
Class 6–10 সব section
```

Class Teacher:

```text
শুধু assigned Class/Section
```

Result calculation marksheet-synced হতে হবে।

---

# 24. Dashboard Button

Admin/Teacher dashboard-এর card format:

```html
<div class="col-6 col-md-4 col-lg-3">
    <a href="result_overview.php" class="text-decoration-none">
        <div class="card dashboard-card bg-gradient-warning-custom text-center py-4 notice-card-hover">
            <div class="card-body">
                <i class="fas fa-chart-pie card-icon"></i>
                <h5 class="fw-bold">Result Overview</h5>
                <small>All class & section result summary</small>
            </div>
        </div>
    </a>
</div>
```

Teacher version-এর small text:

```text
Show your class result summary
```

---

# 25. Attendance

Marksheet-এ:

```text
Working Days
Present
```

Attendance DB থেকে আসে।

Attendance code/result calculation change করার সময় Attendance logic অযথা change করবে না।

---

# 26. Important Development Rule

কোনো bug fix করার সময়:

```text
যে অংশে problem শুধু সেই অংশ change করবে।
```

বাকি:

```text
Design
Database structure
Marks calculation
GPA
Optional subject
Group filtering
Position
Attendance
Print
Watermark
Signature
```

অপ্রয়োজনে change করবে না।

---

# 27. File Delivery Preference

আমি code fix চাইলে:

```text
সম্পূর্ণ PHP file
```

দেবে।

শুধু snippet না, যদি না আমি snippet চাই।

File path স্পষ্ট করবে:

```text
result_system/filename.php
```

সম্ভব হলে ZIP-ও দেবে।

PHP file তৈরি করলে:

```bash
php -l filename.php
```

syntax check করবে।

---

# 28. Debugging Rule

একই fix বারবার কাজ না করলে blindly নতুন fallback add করবে না।

আগে check করবে:

```text
Actual current PHP file
Which wrapper includes it
Database subject IDs
students.optional_subject_id
marks.subject_id
exam_id
student_id
class
section
```

বিশেষ করে URL যদি:

```text
view_marksheet_print.php
```

হয়, তাহলে check করবে wrapper আসলে:

```text
view_marksheet_print_junior.php
```

নাকি:

```text
view_marksheet_print_senior.php
```

load করছে।

---

# 29. Current Priority

সবচেয়ে গুরুত্বপূর্ণ:

```text
Marksheet
Tabulation
Merit List
Result Overview
```

এই চার জায়গায়:

```text
Pass/Fail
Final Total
GPA
Optional Bonus
```

একই student-এর জন্য একই result হতে হবে।

Mismatch হলে marksheet-এর established final rules-কে reference ধরে problem trace করবে।

---

# 30. Instruction for New Chat

এই summary পড়ার পর:

1. নতুন করে project rules invent করবে না।
2. আমি current PHP file upload করলে সেই file-টাই edit করবে।
3. Existing working features delete করবে না।
4. Class 6–10 rules আলাদা করে maintain করবে।
5. Optional subject ID mismatch-এর বিষয়টি সবসময় মাথায় রাখবে।
6. Marks, GPA, Total এবং Pass/Fail accuracy সর্বোচ্চ priority।
7. Code বাংলায় সহজভাবে explain করবে।
8. File path এবং কোন code কোথায় বসবে স্পষ্ট বলবে।
9. SQL প্রয়োজন না হলে SQL দিতে হবে না।
10. Production/result system হওয়ায় calculation change খুব সাবধানে করবে।

## FINAL SOURCE-OF-TRUTH NOTE

আমি নতুন chat-এ যে **current/live PHP file upload করব**, সেই file-এর existing design এবং working code সর্বশেষ source of truth।

এই summary হলো business/calculation rules-এর source of truth।

কোনো conflict হলে আগে আমাকে জানাবে, নিজে থেকে calculation rule পরিবর্তন করবে না।
