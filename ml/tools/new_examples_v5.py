"""Hand-written training questions, version 5 (source = synthetic_manual_v5): longer, situational sentences,
the way students actually type when they describe a problem."""
DATA = {
"registration": """
i tried to register for my courses this morning but the portal says my account is on hold
i am a third year student and need to know how to register for my final year modules
i was admitted this year and i dont know where to start with registering
i registered for six courses but one of them is not showing on my timetable
my friend told me registration closes on friday and i have not started what do i do
i want to add a course that is offered by another department how do i register for it
i registered but i think i chose the wrong elective can i change it before classes start
the registration system accepted my courses but i did not get any confirmation
""",
"tuition_fees": """
i paid my school fees at the bank on monday but the portal still shows a balance
my sponsor will only pay after the semester starts so can i attend classes in the meantime
i have paid half of my fees and need to know when the rest is due
i want to know the total i should pay including tuition and all other charges this year
my father lost his job and i need to talk to someone about paying fees in smaller amounts
i received a bill that is higher than what i paid last semester why is that
i was told i have to clear my balance before i can see my results how do i pay
how do i get proof that i paid my fees because the system does not show it
""",
"admissions": """
i finished grade twelve last year with five credits and would like to know if i can apply for a degree
i applied to study nursing two weeks ago and i want to know if my application was received
i was offered a place but i want to study a different programme can i change
i am working full time and would like to study part time how do i apply
i have a diploma in business and want to know whether i can enter the second year of a degree
my admission letter has the wrong programme on it who should i talk to
i am from another country and need to know what documents i must submit to apply
i missed the application deadline is there any chance of still applying this year
""",
"academic_calendar": """
i am planning to travel home and need to know the exact date the semester ends
my family wants to know when the university will be closed for the december holidays
i would like to know on what date lectures begin next semester
can you tell me the dates of the mid semester break so that i can plan my trip
i need to book my bus ticket so when exactly do we break for the holidays
what are the dates for the next academic year so i can plan my work contract
i want to know in which month the new students arrive for orientation
when should i expect to be back on campus after the long vacation
""",
"accommodation": """
i have been admitted and live far from the university so i need to know how to get a hostel room
i applied for a hostel but never received any feedback who should i ask
my roommate plays loud music at night and i cannot study what can i do
the window in my room is broken and it is getting cold how do i report this for repair
i would like to move from my block to a quieter one is that possible
i am a returning student and want to keep the same room next semester how do i do that
i need to leave the hostel early because of a family problem how do i check out
i would like to know what i am allowed to bring into the hostel and what is banned
""",
"examinations": """
i was too sick to write my exam yesterday and i have a doctors note what should i do
i have three exams in one day and i think that is unfair who do i complain to
i have checked the portal several times but my results for one course are not there
i got a mark that i do not agree with and want to know how to ask for it to be looked at again
i failed one course and want to know if i am allowed to write a supplementary
i lost my exam card and the exam starts tomorrow what do i do
i do not know in which room my exam is being held and cannot find the timetable
i want to know what the university does to students who are found with notes in the exam
""",
"library_services": """
i need a book for my assignment that is not on the shelf how do i find out if it is available
i borrowed a book three weeks ago and forgot to return it what is the penalty
i want to use the library databases from my hostel how do i log in
i would like to know if i can borrow a laptop or use a computer in the library
i am writing my final year project and need help finding journal articles
i lost the book i borrowed from the library and i want to know what i must pay
i need a quiet place to study for my exams are there any reading rooms
i want to know how late the library is open on weekdays and on saturdays
""",
"student_support": """
i have been feeling very low lately and it is affecting my studies who can i talk to
i do not have money for food this week and need some kind of help from the university
i think my lecturer marked me unfairly and i want to make a formal complaint
i am the first in my family at university and feel lost can someone guide me
i want to know if the university can help me find a job after i graduate
i have a disability and need to know what arrangements the university can make for my exams
i am being harassed by another student and do not know who to report it to
i would like to join a club but i do not know which ones exist or how to join them
""",
"department_contacts": """
i need to speak to someone in the finance office so what is their phone number
i want to email the registry about my transcript so what is the address
can you give me the location and opening hours of the examinations office
who exactly should i call if i have a problem with my hostel booking
i need the phone number of the admissions office because i have a question about my application
how can i reach the ict department when my student email is not working
where do i find the dean of students and what are his or her office hours
i am looking for the email address of the department that handles graduation
""",
"general": """
hello i am new here and i would like to know what you can do for me
hi there i would like to ask you a few questions about the university please
good evening i have a couple of questions can you help me
thank you very much that was exactly the information i needed
thanks for your help i will go and do that now
i have already tried everything you suggested and it still does not work
that is not what i was asking about please try to understand my question
i am not sure what to ask but i need some guidance about the university
""",
"out_of_scope": """
i would like to know what the weather will be like this weekend because i want to travel
can you recommend a good restaurant in town where i can take my friends
i need help to write a letter to my landlord about the broken geyser
what is the best way to prepare nshima and relish for a big family meal
can you tell me who is going to win the football match this weekend
i want to buy a second hand car so what should i look out for
how do i fix my phone because it keeps switching itself off
could you tell me the latest news about the government and the economy
i need someone to write my essay on the causes of the first world war
can you explain to me how to solve quadratic equations
how do i apply for a passport because i am travelling abroad
which medicine should i take for a bad cold and a sore throat
""",
}
