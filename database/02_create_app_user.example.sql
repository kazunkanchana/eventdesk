-- After creating the database, we will create a user account which we allow to use the databasee. we will not use root account as if the app contains a bug, it will expose the root access which lead the 3rd parties to abuse the whole database.
-- @localhost means this user connect from this pc only. same user (eventdesk_app) connect from elsware consider as a different user.  

CREATE USER 'eventdesk_app'@'localhost'
  IDENTIFIED BY 'CHANGE_ME';


-- then we will grant database (eventdesk) access to the created user account -->  eventdesk_app@localhost
-- 'eventdesk.*' means all the tables inside the eventdesk database.
GRANT SELECT, INSERT, UPDATE, DELETE
  ON eventdesk.*
  TO 'eventdesk_app'@'localhost';