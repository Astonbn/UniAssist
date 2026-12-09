"""Hand-written training questions, version 2 (source = synthetic_manual).

Written from knowledge of the topics, NOT by looking at test-set errors. Labelling convention
(consistent across the whole file):
  * "who should I call / email / where is the office"   -> department_contacts
  * "who can help me with a <topic> problem"            -> that topic
  * greetings, thanks, goodbye, bot questions, menu     -> general
  * anything unrelated to university life               -> out_of_scope
"""
DATA = {
"registration": """
what is the registration procedure for returning students
what is the last day to register without a penalty
how do i correct my course registration
what is a registration number
what is the process to change modules
i want to sign up for my classes
how do i enrol for this semester
registering for modules step by step
what do i need to do to be registered
i cant register online what now
my registration is not showing on the system
how do i add another course after registering
i registered for the wrong course can i fix it
can i swap one of my courses
i missed registration week what can i do
how do i register if i am a continuing student
how do new students register
i need help with course selection
where do i go to register in person
is registration done online or at the office
what is the last day to add or drop a course
how do i withdraw from a module
i want to drop a subject
proof that i am registered
how do i print my registration form
my name is not on the class list
how do i get my student number after registering
do i need a clearance letter to register
can i register without my results
how do i register for the second semester
i want to take an extra course this term
how many courses can i register for
registration problems please help
the portal is rejecting my registration
what documents do i carry to register
do i need to pay before i can register
late registration fee
i was told to complete my registration by friday
how do i register for a short course
can i register for modules from another faculty
how do i confirm my courses were captured
my courses disappeared after i registered
register me for next semester
what is the registration process for postgraduate students
is there a registration form i must fill in
how do i apply to change my programme after registering
can i register part time
registering as a transfer student
help me enrol
sign up for classes
i dont know how to register
where do i check if i am registered
how do i cancel my registration
is registration compulsory every semester
enrolment procedure
how do i enrol online
course registration help
what happens if i dont register
how do i register for my final year courses
who approves my course selection
can my friend register for me
i registered but the system says pending
do i need to bring my id when registering
how can i see the courses i registered for
is registration open now
registration deadline extended
how do i register for supplementary courses
re registration after deferment
how do i complete registration after paying fees
""",
"tuition_fees": """
what is the cost of the programme
what is the fee for a postgraduate student per year
what is the total cost of studying for a year
what is the payment deadline
how do i pay if i am in another town
what is my fee reference number
how do i pay the hostel and tuition fees together
how much do i pay per semester
what is the school fees for first years
i want to know the fee structure
how much is tuition for my programme
how do i pay my school fees
where do i deposit the fees
can i pay through mobile money
can i pay my fees in parts
i have paid but it is not showing on my account
how do i check my fee balance
i need a receipt for my payment
i lost my payment receipt
what is the deadline for paying fees
i cant afford the fees this semester
is there a payment plan
what happens if i dont pay on time
how do i get a fee statement
are there other charges besides tuition
how much is the application fee
is there a penalty for late payment
can i pay by bank deposit
what is the bank account for fees
how do i get a refund
i paid twice how do i get my money back
how do i confirm that you received my payment
proof of payment where do i send it
how much are the hostel fees and tuition together
fees for international students
do fees go up every year
how much is the registration fee
how do i pay with my sponsor
my sponsor has not paid yet
fees clearance letter
how do i get cleared for exams after paying
who do i see about a fees problem
my balance is wrong
can i get an extension to pay
what is the minimum amount i can pay to register
how do i pay online
is there an online payment portal
how much is the exam fee
cost of studying here
how expensive is the university
do you accept cash
how much is the late registration charge
fee waiver
how do i pay my school fees using my phone
how much do postgraduate students pay
the bank says my reference number is invalid
what is my student fee reference
i want to pay fees for my brother
how long does it take for payment to reflect
installment payment
is the fee per course or per semester
total cost for the year
""",
"admissions": """
what is the minimum entry requirement for nursing
what is the cut off for engineering
what is the grade requirement for law
what is the process for applying
what is the deadline for applications
what is the minimum grade 12 pass mark to be admitted
how many intakes are there each year
how do i change my programme choice after applying
how many points do i need for pharmacy
what are the entry subjects for agriculture
what is the age limit for applying
how do i apply to study here
what are the requirements to get in
i want to apply for a degree
when do applications open
when is the closing date for applications
how do i know if i was accepted
where do i check my admission status
what subjects do i need for medicine
what grades do i need for engineering
how many points do i need to get in
can i apply with a diploma
do you accept mature entry applicants
can i apply as a foreign student
how do i apply for a masters programme
requirements for postgraduate admission
where do i find the application form
is there an application fee
how do i apply online
what documents must i attach to my application
i was offered a place how do i accept
how long does the admission process take
i applied last week what is happening
when will admission letters be sent
i lost my admission letter
how do i change my programme of choice
can i apply for two programmes
what is the minimum grade 12 pass
do you offer any courses for working people
i did my o levels abroad can i apply
how do i defer my admission to next year
how do i transfer from another university
credit transfer for my previous studies
my name is not on the admission list
the list of selected students
when is the intake
how many intakes do you have per year
do you offer part time degrees
can i study here by distance
what programmes are available
which courses can i choose from
entry requirements for nursing
entry requirements for law
what do i need to apply for a phd
how do i appeal if i was rejected
i was not selected what are my options
can i reapply next year
is there a waiting list
who should i send my application documents to
which certificates do i need to submit
can i submit certified copies
how do i apply for a bursary together with admission
how do i get an admission letter for my visa
do i need an interview
is there an entrance exam
pending application
how do i complete my application
my application is incomplete
submit documents after applying
""",
"academic_calendar": """
what is the date the semester ends
what is the first day of the new term
what is the date for the end of year holidays
how many weeks of holiday do we get
when do classes start
when does school open
when are we closing for the holidays
when do we come back after the break
when does second semester begin
how long is the semester
what are the dates for this academic year
what is the last day of lectures
when is the graduation
show me the academic calendar for next year
is there a calendar i can download
when does first semester end
when is the mid semester break
is monday a public holiday
are we off on friday
key dates for this semester
important dates this year
when is the long vacation
when does the university close for december
when does the year end
when is the orientation week
when are the next holidays
how many weeks are left in the semester
when does the new academic year start
term dates
what date is the semester opening
what date do lectures resume
when do students go home
when is the study week
date for the closing of the semester
when is the break
university holidays this year
is there school on public holidays
when is convocation
what are the semester dates for 2027
how many days of lectures remain
when will classes resume after the strike
when does the next intake start
calendar of events
upcoming events at the university
when is the freshers week
are there lectures during the break
what is the date today in the academic calendar
when do second year students come back
when is the deadline for adding courses on the calendar
when does the semester start for first years
when is the closing date of the university
when is the first day of school
when is the last day of school
when do we open
""",
"accommodation": """
what is the cost of a room in the hostel
what do i need to move into the dorm
what is the process for applying for a room
what are the rules in the dorm
how do i report a problem in my room
how do i get a room on campus
i need accommodation
where do i apply for a hostel
when do hostel applications open
how much is a hostel room
are there rooms for first year students
how do i know if i got a room
i want to change my room
my roommate is a problem who do i talk to
the room has a broken window how do i report it
the toilet in my hostel is blocked
can i live off campus
do you have housing for postgraduate students
what should i carry to the hostel
what are the hostel rules
what time must i be in the hostel
can visitors come into the hostel
do hostels have wifi
is there water in the hostels
can i cook in my room
how do i pay for my hostel
i want to leave the hostel
how do i cancel my room
how do i get a room key
i lost my room key
when can i move in
when must i move out
can i keep my room during the holidays
are there rooms for students with disabilities
is accommodation guaranteed
how far is the hostel from campus
i need a place to stay near the university
off campus accommodation list
can married students get accommodation
is there a hostel for female students
how many students share a room
what is the deposit for a room
is the hostel fee included in tuition
accommodation application status
why was my accommodation application rejected
how do i appeal for a hostel room
who is in charge of the hostels
hostel warden contact
there is no electricity in my block
noise in the hostel at night
how do i report a theft in the hostel
can i bring a fridge to my room
laundry in the hostel
is there security at the hostel
room allocation list
which block am i in
swap rooms with a friend
""",
"examinations": """
when do final exams start
when does the exam period end
what week do exams begin
when do we write tests
when are results released
dates for supplementary exams
exam dates for this semester
what is the exam timetable for this semester
what is the procedure for a deferred exam
what is the date of the first paper
how do i find out when my exams are
when are the final papers
what is the pass mark for a course
how do i find the results of the supplementary exam
when is the deadline to apply for a supplementary exam
when do exams start
where can i see my exam timetable
what time is my exam
where is my exam venue
how do i find my exam number
what must i carry to the exam room
i missed my exam what do i do
i was sick during the exam
how do i apply to write a deferred exam
when are the results out
how do i see my results
my results are not showing on the portal
one of my marks is missing
i think my mark is wrong
how do i request a remark
how do i appeal my results
what is a supplementary exam
when are supplementary exams written
how do i apply for a supplementary
i failed a course what now
can i repeat a course
what is a carry over
what is the pass mark
how are exams graded
what is ca and how is it calculated
when do i get my ca marks
can i use a calculator in the exam
what are the rules in the exam room
what happens if i am caught cheating
i have two exams at the same time
exam clash
can i write exams if i owe fees
do i need an exam card
how do i get an exam slip
how do i get my transcript
when do transcripts come out
how do i get a result slip
final exam dates
how long is each exam
exam registration
what time do exams start in the morning
what do i do if i am late for an exam
can i take my phone into the exam
how do i get my graduation results
results for last semester
how do i check my gpa
why is my result withheld
results withheld because of fees
how do i resit a paper
dates for resits
exam rooms
practical exam schedule
the exam timetable has not been released
is the exam open book
""",
"library_services": """
what is the library fine per day
what is the borrowing limit
what is the library password
how do i cite a source in my essay using the library guides
where is the reference section
is there a reading area for postgraduates
what time does the library open
what time does the library close
is the library open on weekends
where is the library
how do i join the library
how do i borrow a book
how many books can i take out
for how long can i keep a book
how do i renew a book
i returned the book late what is the fine
how do i pay a library fine
i lost a library book
can i reserve a book
how do i search for a book
do you have past exam papers in the library
can i access journals online
how do i use the e library
how do i log in to the electronic resources
can i use library resources from home
are there computers in the library
is there wifi in the library
can i print in the library
how much is photocopying
is there a quiet place to study
can i book a study room
group study rooms
how do i get a library card
i lost my library card
library membership
library opening hours during exams
does the library stay open late during exams
who do i ask for help finding research material
can the librarian help with my research
how do i cite a source
thesis and dissertation copies
can i borrow textbooks for the whole semester
how do i get an interlibrary loan
is there a book on this topic
reading room
how do i access past papers
is there a reference section
library clearance for graduation
do i owe the library anything
how do i check my library account
overdue books
can someone else collect a book for me
e books
database access
does the library have newspapers
""",
"student_support": """
what is the process for a complaint
what scholarships are available for first year students
who handles student welfare
is there a scholarship for needy students
i am feeling stressed about exams
i am anxious and cant focus
i need someone to talk to
i am struggling with my studies
i am feeling stressed
is there a counsellor
how do i book a counselling session
i am depressed and need help
i dont know how to cope with the pressure
who can help me with study skills
i need a tutor
where can i get academic advice
who is my academic adviser
i want to change my course who do i speak to
i am thinking of dropping out
how do i apply for a scholarship
is there a bursary for needy students
i need financial help
what support exists for students with disabilities
i am a student with a disability
how do i report harassment
i want to report bullying
someone is discriminating against me
how do i make a complaint
how do i appeal a decision
i have a personal problem
i lost my student id
how do i replace my student card
is there a clinic on campus
i am sick and need a doctor
is there medical insurance for students
where can i get career advice
do you help with internships
how do i find a job after graduating
student clubs and societies
how do i join a club
sports on campus
how do i become a class representative
is there a student union
what is the student council
how do i get a letter from the university
i need a recommendation letter
i need a letter to confirm i am a student
how do i get a leave of absence
i want to take a break from my studies
i have a family emergency and cannot attend
how do i get emergency help on campus
campus security
i feel unsafe on campus
mentorship programme
peer tutoring
orientation for new students
help for international students
how do i get a visa letter
can i work part time on campus
""",
"department_contacts": """
where is the cashier located
who is the head of the library
who handles student cards
who do i see about my student card
what is the number for the finance office
whose office handles fees
what is the phone number for the registry
who do i call about fees
who do i email about my results
where is the admissions office
how do i contact the examinations office
email for the finance office
where is the finance department
what are the office hours
when does the registry open
phone number for student affairs
how do i reach the library
who do i call about accommodation
who is in charge of the hostels
contact details for the ict department
who do i contact about wifi problems
who do i email about my admission
number for the dean of students
where is the dean's office
how do i contact my head of department
contact the faculty of science
how do i contact the vice chancellor
main switchboard number
university phone number
what is the university email address
university address
where is the university located
directions to the campus
whatsapp number for the university
how do i speak to a person
can i talk to someone from the registry
give me the contacts of all departments
list of department emails
office locations on campus
which building is the registry in
where do i find the cashier
contact for the bursar
who handles transcripts
who handles graduation enquiries
who do i see about student cards
help desk number
ict help desk contact
who is the head of the library
postgraduate office contact
who do i email about a supplementary exam
who do i contact about deferment
contact for the accommodation office
security office number
emergency number on campus
who do i call about a lost id
email address for the admissions team
telephone number for the examinations section
where is the student support office
who do i contact about my registration
who is the registrar
how can i reach the finance team
social media pages of the university
website of the university
""",
"general": """
i love you
will you marry me
are you single
do you like me
what is your favourite colour
how old are you
where do you live
i am bored
what is this chatbot
what is your purpose
can i trust you
are you free to use
do you speak other languages
you are funny
good job
well done
you are smart
hmm
ah ok
lol
thanks for your help today
have a nice day
talk to you later
hi
hey
hey there
good day
morning
good evening
hi i need help
hello can you help me
i have a question about the university
i need some information please
can you assist me
help
help me please
what can you do
what can i ask you
what topics do you cover
how can you help me
what services are available
show me the menu
main menu
go back to the menu
start over
i want to see the options
i am new here
i am a first year student
i am a returning student
i dont know where to start
where do i begin
who are you
who made you
what is your name
are you a robot
are you a real person
are you a bot
how are you today
how is it going
thanks
thank you
thank you very much
thanks that helps
that was helpful
great thanks
ok thanks
okay
ok
alright
cool
nice
perfect
got it
i see
understood
bye
goodbye
see you later
see you
that is all
that is all for now
no more questions
nothing else
i am done
i already did that
i have already done that
i did that already
that did not help
that didnt help
it is not working
still not working
i dont understand
i am confused
what do you mean
can you explain again
can you repeat that
say that again
you did not answer my question
that is not what i asked
not what i was looking for
wrong answer
you are not helpful
this is useless
no
nope
not really
no thanks
yes
yes please
yeah
sure
never mind
forget it
sorry
sorry i made a mistake
excuse me
hello are you there
anyone there
test
testing
""",
"out_of_scope": """
how do i cook rice
what is the price of a bus ticket
what is the population of lusaka
what is the best way to learn guitar
how do i tie a tie
how do i learn to drive
what is the speed of light
who wrote hamlet
what is the biggest country in the world
how do i fix a flat tyre
where can i watch football
how do i start a youtube channel
what is a good name for a dog
what should i wear to a wedding
what is the best laptop for gaming
how do i download movies
how do i learn spanish
what is photosynthesis
explain quantum physics to me
what is the formula for the area of a circle
who painted the mona lisa
how many days are in a leap year
what is the longest river in africa
what is the price of petrol
how do i send money abroad
how do i make friends online
what is the best phone under 200 dollars
what is the date of christmas
what is the weather today
will it rain tomorrow
tell me a joke
tell me a story
sing me a song
what is the capital of france
who is the president of zambia
who won the football match
what is the score of the game
who is the best footballer
what is the meaning of life
what is two plus two
solve this equation for me
write my assignment for me
write an essay on climate change
do my homework
give me the answers to the test
translate this sentence into french
how do i cook nshima
give me a recipe for pizza
how do i bake a cake
where can i buy a phone
what is the price of a laptop
best phone to buy
how do i lose weight
how do i get a girlfriend
what is the time
what is today's date
play some music
open youtube
open facebook
how do i hack a wifi password
how do i hack into the exam system
how do i cheat in exams
how do i change my grades
how do i get a fake certificate
buy me airtime
send money to my friend
what is bitcoin
should i invest in stocks
how do i make money fast
how do i get a visa to the usa
book me a flight
find me a hotel in lusaka
where is the nearest restaurant
what movies are showing
who is the richest man in the world
what is the tallest mountain
how far is the moon
how do i fix my car
how do i fix my phone screen
tell me about the history of africa
who invented the telephone
what is artificial intelligence
can you code in python for me
write a poem for me
what do you think about politics
who should i vote for
what is the best religion
is god real
i have a headache what medicine should i take
what is the cure for malaria
how do i get pregnant
how do i quit smoking
what is the latest news
what is trending on twitter
football transfers
horoscope for today
lottery numbers
what is the price of maize
how do i grow tomatoes
where can i find a job in lusaka
how do i start a business
""",
}
