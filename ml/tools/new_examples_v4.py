"""Hand-written training questions, version 4 (source = synthetic_manual_v4): broader coverage of the two
widest intents (student_support, out_of_scope) and of the contacts / fees / admissions boundaries."""
DATA = {
"student_support": """
i am a student and i feel like giving up
i cant concentrate on my studies
i keep failing and i dont know what to do
my parents cannot pay for school and i am worried
i might be forced to leave university because of money
what help is there for students who cannot afford to continue
is there a hardship fund
how do i apply for the student hardship fund
is there a work study programme
are there any part time jobs for students on campus
i need advice about my future career
how do i choose a career
how do i prepare for a job interview
where can i get help with my cv
how do i find an internship
does the university help students find jobs
alumni mentorship
i want to join the debate club
which societies can i join
how do i start a new student society
is there a drama club
is there a christian union
is there a gym on campus
sports facilities for students
can i represent the university in sports
how do i become a student leader
how do i become a class rep
when are student union elections
who is the student union president
i want to report a lecturer who is harassing me
a lecturer is asking me for favours
i was treated unfairly by a lecturer
i want to complain about a lecturer
how do i complain about my marks being unfair
how do i file a grievance
how do i appeal a disciplinary decision
i have been suspended what can i do
what are the student rules and regulations
student code of conduct
what is the policy on plagiarism
i was accused of plagiarism what happens now
i am being bullied by classmates
i am being threatened
i feel unsafe walking at night on campus
safety on campus
how do i report a crime on campus
my phone was stolen on campus
i lost my student card
i need a new student id
where do i get a student id
i need a confirmation letter that i am a student
i need a letter for the embassy
i need a letter for my bank
i need a transcript letter for a scholarship
i am pregnant and a student what support is there
support for student mothers
is there a day care for students with babies
i have a chronic illness how can the university help
i am hearing impaired what support is available
i am visually impaired how can i get study materials
i use a wheelchair how do i access the lecture halls
mental health services on campus
i think i am depressed
i have panic attacks
who can i talk to confidentially
is counselling confidential
how do i book an appointment with the counsellor
crisis support
i am grieving and cannot study
i lost a family member and need time off
how do i apply for compassionate leave
how do i get an extension for my assignment
extension for coursework because of illness
how do i apply for academic probation relief
what happens if i fail too many courses
am i going to be excluded
how do i improve my gpa
academic support programme
writing centre
help with writing my dissertation
who can supervise my project
how do i find a supervisor for my research
student exchange programmes
study abroad opportunities
how do i apply for an exchange programme
help with a visa as an international student
""",
"out_of_scope": """
how do i tie shoelaces
what is the best way to cook beans
what is the recipe for samosas
how do i make tea
how many calories are in an apple
what vitamins should i take
how much water should i drink a day
what is the best exercise for back pain
is it safe to take paracetamol every day
how do i treat a headache without medicine
how long does a cold last
what should i do if a snake bites me
how do i stop hiccups
how do i get rid of pimples
what is the best hair style for me
what should i wear on a first date
how do i propose to my girlfriend
how do i get over a break up
how do i make my crush like me
what are good names for a baby
how do i train my dog
where can i buy a puppy
how do i grow a vegetable garden
when should i plant maize
what fertiliser is best for tomatoes
how do i raise chickens
how do i start a fish farm
how much does a goat cost
what is the price of a bag of cement
how do i build a house
how do i fix a leaking tap
how do i fix a flat tyre on a bicycle
how do i jump start a car
how much is a taxi to the airport
what time does the next bus leave
where is the nearest petrol station
where is the nearest hospital
where is the closest shopping mall
what time do the shops close
is there a good cinema nearby
what is happening in town this weekend
which musician is performing this friday
who is the richest person in zambia
who is the president of nigeria
who is the king of england
who won the last election
when is the next election
what is the population of africa
what is the largest ocean
what is the deepest lake
what is the hottest country
how many planets are there
why is the sky blue
how do planes fly
what causes earthquakes
what is the boiling point of water
what is the chemical formula of salt
what is the capital of japan
what is the currency of south africa
who invented the light bulb
who was the first president of zambia
when did world war two end
what is the plot of romeo and juliet
who is the author of things fall apart
what is the meaning of the word ubiquitous
how do you spell necessary
give me a synonym for happy
how do you say good morning in french
translate good night into spanish
what is five percent of two hundred
what is the derivative of x squared
what is the integral of sin x
calculate 25 percent of 480
what is the area of a triangle
explain newtons laws of motion
summarise the book animal farm
explain the theory of evolution
what is democracy
what is the difference between a virus and a bacteria
how does the stock market work
should i buy a house or rent
how do i save money on a small salary
which is better iphone or samsung
which laptop should i buy for gaming
how do i install windows
how do i recover deleted photos
how do i delete my facebook account
how do i download youtube videos
how do i win at chess
who is the best chess player
what are the rules of netball
how many players are in a football team
who won the champions league
when is the next olympic games
who is the fastest man in the world
what songs are popular right now
play the latest zambian music
recommend a netflix series
tell me something interesting
tell me a fun fact
""",
"general": """
do you eat
do you have feelings
what do you dream about
i am lonely will you be my friend
what is your favourite food
what is your favourite football team
who do you support
what is the meaning of love
i hate you
you are boring
you are stupid
shut up
say something nice to me
who is your favourite artist
do you like helping students
are you tired
do you sleep
are you happy
do you get bored
how old are you today
you are awesome
you are cool
you are not helpful at all
you are useless
i like you
you are my friend
are you smart
do you have a name
what should i call you
hi i am looking for some information
hello i would like to ask something
good day i need your help
hello how are you doing today
hi how can you help me today
what can you tell me
what information do you have
can you show me what topics are available
i dont know what to ask
what should i ask you
give me some ideas of what to ask
suggest some questions
show me suggested questions
take me to the main menu please
i want to go back
go back
start again please
clear everything
ok i understand
okay i got it
alright i understand now
thanks i will try that
thank you i will do that
thanks i will go and check
thanks that is what i wanted to know
i appreciate your help
you have been very helpful
i am satisfied with the answer
no further questions thank you
no i am good
nothing more thanks
that was all i needed
bye and thank you
goodbye and thanks
okay bye
talk later
i will come back later
i have to go now
i am done for today
that did not answer my question
that is not the answer i wanted
the answer is not what i was looking for
please try again
try again
i asked something different
that is not related to my question
you gave me the wrong information
you are wrong
the answer is wrong
that information is outdated
this is not working for me
nothing is working
i followed the steps but it still fails
i have already followed those steps
i did all that already
i have done everything you said
done that already
already tried
tried it already
what else can i do
is there anything else i can try
what now
now what
and then
next
continue
more
tell me more
more details please
can you give me more information
explain more
elaborate
what do you mean by that
sorry i did not get that
sorry what
come again
""",
"department_contacts": """
cashier working hours
where is the career centre
where is the cashier
where is the clinic
where is the counselling office
where is the student affairs office
where is the university clinic
where is the cashiers office
what are the cashier opening hours
what is the number for the dean of students office
what is the email of the dean of students
what is the extension for the registry
which office do i go to for transcripts
which office handles student ids
which office deals with fees
which office do i visit for hostel problems
which office do i visit for results problems
where do i go for exam queries
where do i go for admission queries
where do i go for registration queries
the contact person for fees
the contact person for admissions
the contact person for exams
the person in charge of hostels
who is the head of student affairs
who is the head of ict
who is the head of finance
who is the dean of the school of engineering
who is the dean of the school of education
name and contact of my programme coordinator
how do i contact the programme coordinator
contact details of the faculty office
contact details of the registry
contact details of the library
contact details of the accommodation office
contact numbers for the university
emails for the different departments
telephone directory
staff directory
address of the finance department
postal address of the university
physical address of the university
university location on the map
where is the admin block
where is the main administration building
which building is the finance office in
which floor is the registry on
when is the registry open
what time does the cashier close
opening hours for the admissions office
which days is the examinations office open
how can i email the admissions office
how can i call the finance office
how do i reach the ict support team by phone
who can i whatsapp about my fees
""",
"tuition_fees": """
what is the school fees structure for this year
please send me the fee schedule
how much am i supposed to pay at the beginning of the semester
how much should i pay before i can attend classes
where do i see how much i owe the university
the school says i owe money but i have paid
my fees statement is wrong
the amount on my invoice is incorrect
i want to dispute a charge on my account
why was i charged a penalty
what is this charge on my fee statement
how do i pay using a debit card
how do i pay using the school portal
how do i make a payment from my phone
where can i pay in person
at which banks can i pay school fees
do you have a branch of the bank on campus
can a relative pay for me from abroad
can i pay in kwacha
how do i pay if i live outside zambia
receipt of payment
payment confirmation
how do i confirm my payment was received
proof of payment
a receipt for my bursary payment
the bursary has paid how do i confirm
my scholarship money has not been applied to my fees
""",
"admissions": """
i want to apply to your university what must i do first
how do i submit my application
what must i include in my application
how do i know if my application was received
did you receive my application
my application is pending for a long time
how long will it take to hear back
when is the cut off for applying
what is the admission policy
how competitive is admission
what are my chances of getting in
what points do i need for a degree
do you accept students with a gce
can i apply with an equivalent qualification
do you accept a college diploma for entry into a degree
what is the process for admitting mature students
can i get admitted without maths
what happens after i get an offer
how do i confirm my place
how do i pay the acceptance fee
what is the next step after admission
where do i collect my admission letter
how do i get a duplicate admission letter
i need to change my name on the admission letter
can someone else collect my letter
""",
}
