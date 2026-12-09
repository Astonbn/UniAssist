"""Hand-written conversational examples (v6). The ML model learns them all as "general"; the finer split (thanks, goodbye, ...) is done by data/conversation_patterns.json."""
DATA = {
"not_resolved_": """
that is not what i asked
you did not answer my question
this is not helping me
that answer does not help
i tried that and it did not work
i have done everything you said and nothing changed
that is the wrong answer
your answer makes no sense
i do not follow
can you say that differently
could you put that in simpler words
i am still confused
i am lost
that was not clear
what does that even mean
this does not solve my problem
you keep giving me the same answer
you are repeating yourself
the information you gave me is wrong
that is out of date
the link you gave does not work
i already followed those steps
i already did that and it failed
i did all of that already
nope that is not it
no that is not what i meant
no that was not my question
not that one
that is useless to me
i need a real person not a bot
you are not understanding me
i asked something different
that is irrelevant
this makes no sense to me
still nothing works
it is still not working after that
i followed the instructions but got an error
the steps you listed do not work for me
what else can i try
is there anything else i can do
any other option
so what should i do now
now what do i do
that did not fix it
it did not help at all
i am still stuck
can you explain that again
please repeat that
come again please
sorry i did not get that
sorry what
i do not get it
that is not correct
you misunderstood me
that is unhelpful
this bot is not helping
""",
"goodbye_": """
ok bye
bye bye
see you
see you later
see you tomorrow
talk to you later
i will be back later
i am off now
i am going now
i need to leave now
got to run
gotta go
good night
have a good one
have a great day
take care
cheers bye
thanks and goodbye
thanks that is all i needed
that is all for now
that is all i wanted to ask
that will be all thank you
no further questions
i have nothing else to ask
nothing else for today
i am finished
we are done here
all done
im done thanks
see ya
later
farewell
end chat
close this chat
""",
"thanks_": """
thank you
thanks
thanks a million
many thanks
thanks so much
thank you that was helpful
thanks that solved it
great thanks
perfect thank you
brilliant thanks
awesome thanks
that is great
that is perfect
that is exactly what i needed
that answers my question
that makes sense now
ok i understand
ok thank you
okay thanks
ok great
alright thanks
good to know
nice one
very helpful
you have been helpful
you were a big help
much appreciated
i really appreciate it
thanks for the quick answer
thanks for the info
thanks i will do that
thanks i will try that
noted thanks
""",
"bot_identity_": """
who are you
what is your name
what should i call you
are you a real person
are you a human
am i talking to a robot
are you an ai
is this a bot
who made you
who created this chatbot
who built you
how do you work
how does this assistant work
what can you do
what are you able to help with
what is uniassist
tell me about yourself
introduce yourself
how are you today
how are you doing
how is your day
are you having a good day
do you have a name
do you get tired
do you sleep
are you smart
are you better than other chatbots
can i trust your answers
are your answers accurate
do you store my messages
where does your information come from
how old are you
you are funny
you are great
i like talking to you
""",
"general": """
hi there
hello bot
hey there
good evening
good day
hiya
anyone here
are you there
i have a question
i need help
i need some help please
can you help me
can i ask you something
can i ask something
i want to ask a question
help
help me please
menu
show menu
main menu
what topics can i ask about
what can i ask you about
what subjects do you cover
show me the topics
yes
yes please
no
no thanks not now
maybe
""",
}
