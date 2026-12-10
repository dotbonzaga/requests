<?php

namespace Dotbonzaga\Requests;

enum Methods
{
    case GET;
    case POST;
    case PUT;
    case PATCH;
    case DELETE;
    case OPTIONS;
    case HEAD;
}